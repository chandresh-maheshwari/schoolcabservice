<?php

namespace App\Http\Controllers;

use App\Support\LogModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SplFileObject;

class ActivityLogController extends Controller
{
    private const HEADER = '/^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] (.+?)\.(DEBUG|INFO|NOTICE|WARNING|ERROR|CRITICAL|ALERT|EMERGENCY)\b:?[ \t]*/';
    private const PAGE_SIZES = [10, 25, 50, 100];
    // UTC cutoff for the retired Parent App subscription requests. Keep new failures visible.
    private const SUBSCRIPTION_WARNING_CUTOFF = '2026-12-24 13:15:04';
    private const LEVELS = ['ERROR', 'WARNING', 'INFO', 'CRITICAL', 'DEBUG', 'NOTICE', 'ALERT', 'EMERGENCY'];
    private const SOURCES = ['Admin Panel', 'School Panel', 'Mobile Panel - Parent', 'Mobile Panel - Driver', 'System (Laravel)', 'Unknown'];

    private function mobileErrorSource(string $details, ?string $actor): ?string
    {
        $role = strtolower(trim((string) $actor));
        if (!in_array($role, ['parent', 'driver'], true)) {
            // Shared screens and unauthenticated errors may have no reliable role.
            $role = match (true) {
                (bool) preg_match('~^Request URL: (?:https?://[^/]+)?/api/mobile/driver(?:/|[?\s]|$)~mi', $details),
                (bool) preg_match('~^Operation: trip\.(?:startTrip|completeStop|pauseTripForEmergency|verifyPickup|cancelPickup|dropChild|updateDriverLocation|handoverEmergencyTrip|resetTrip)\s*$~mi', $details) => 'driver',
                (bool) preg_match('~^Request URL: (?:https?://[^/]+)?/api/mobile/(?:parent-profile|children|leave-requests|support-requests|emergency-contacts|feedback)(?:/|[?\s]|$)~mi', $details),
                (bool) preg_match('~^Request URL: (?:https?://[^/]+)?/api/subscriptions/current/?(?:[?\s]|$)~mi', $details),
                (bool) preg_match('~^Operation: (?:payment\.getSubscriptionDetails|trip\.(?:getChildTracking|getChildRoutePreview))\s*$~mi', $details) => 'parent',
                (bool) preg_match('~^Module: Driver\s*$~mi', $details) => 'driver',
                (bool) preg_match('~^Module: (?:Parent|Tracking)\s*$~mi', $details) => 'parent',
                default => null,
            };
        }
        return $role ? LogModules::activitySource('Mobile App', $role) : null;
    }

    private function activityRows(string $module, ?string $role, array $filters): \Illuminate\Database\Query\Builder
    {
        $table = $module.'_logs';
        $query = DB::table($table)
            ->select(['id', 'message', 'performed_by', 'performed_by_type', 'source', 'created_at']);
        // Filter event timestamps only. Creation history can predate the selected range.
        if (isset($filters['from'])) {
            $query->where('created_at', '>=', \Carbon\CarbonImmutable::parse($filters['from'], 'Asia/Kolkata')->utc());
        }
        if (isset($filters['to'])) {
            $query->where('created_at', '<', \Carbon\CarbonImmutable::parse($filters['to'], 'Asia/Kolkata')->addDay()->utc());
        }
        $adminSources = ['Admin Panel', 'admin_panel'];
        switch ($filters['source'] ?? null) {
            case 'Admin Panel':
                $query->whereIn('source', $adminSources)->where('performed_by_type', '!=', 'school');
                break;
            case 'School Panel':
                $query->where(fn ($q) => $q->whereIn('source', ['School Panel', 'school_panel'])
                    ->orWhere(fn ($legacy) => $legacy->whereIn('source', $adminSources)->where('performed_by_type', 'school')));
                break;
            case 'System':
                $query->whereIn('source', ['System', 'system']);
                break;
            case 'Mobile Panel - Parent':
            case 'Mobile Panel - Driver':
                $query->whereIn('source', ['Mobile App', 'mobile_app'])->where('performed_by_type', $role);
                break;
        }
        if ($role !== null && $module === 'driver') {
            // Older mobile writes copied trip progress into the driver row.
            // Only exclude confirmed snapshot-only changes, before pagination.
            $query->whereNot(function ($snapshot) {
                $snapshot->where('action', 'updated')
                    ->where('source', 'Mobile App')
                    ->whereNotNull('new_values->changed_fields')
                    ->whereIn('new_values->changed_fields', [
                        'stops_json', 'last_completed_stop_index',
                        'stops_json,last_completed_stop_index',
                        'last_completed_stop_index,stops_json',
                    ]);
            });
        }
        if ($role === null && $module === 'school') {
            // Keep the original audit rows. Collapse only repeated physical deletes
            // for the same school and timestamp, before counting and pagination.
            $physicalDelete = static function (string $alias): string {
                return "({$alias}.action = 'permanent_delete' OR ({$alias}.action = 'deleted'
                    AND {$alias}.old_values IS NOT NULL AND {$alias}.new_values IS NULL))";
            };
            $query->whereNot(function ($duplicate) use ($physicalDelete) {
                $duplicate->whereRaw($physicalDelete('school_logs'))
                    ->whereExists(function ($later) use ($physicalDelete) {
                        $later->selectRaw('1')->from('school_logs as newer')
                            ->whereColumn('newer.school_id', 'school_logs.school_id')
                            ->whereColumn('newer.created_at', 'school_logs.created_at')
                            ->whereColumn('newer.id', '>', 'school_logs.id')
                            ->whereRaw($physicalDelete('newer'));
                    });
            });
        }
        $query
            // Removing a school also purges dependent rows. Keep these in
            // the audit tables, but exclude them before counting and paging.
            ->unless($role !== null || in_array($module, LogModules::PERMANENT_DELETE_MODULES, true), function ($query) {
                $query->whereNot(function ($delete) {
                    $delete->where('action', 'deleted')->whereNotNull('old_values')->whereNull('new_values')
                        ->where('source', '!=', 'Mobile App');
                })->where('action', '!=', 'permanent_delete');
            })
            // Soft deletes retain the updated row. A physical DELETE has no after-image.
            ->selectRaw("CASE WHEN action = 'deleted' AND new_values IS NOT NULL THEN 'soft_delete'
                WHEN action = 'deleted' AND old_values IS NOT NULL THEN 'permanent_delete'
                ELSE action END AS action");
        $query->addSelect($module.'_id as record_id')->selectRaw('? AS record_module', [$module]);

        // A mobile action belongs to its actor. Panel changes follow the record's
        // creation, never a later mobile edit or a different module with the same ID.
        $mobile = ['Mobile App', 'mobile_app'];
        $panels = ['Admin Panel', 'admin_panel', 'School Panel', 'school_panel'];
        $actions = ['created'];
        $special = match ($module) {
            'driver_emergency', 'emergency_incident' => 'reported',
            'trip' => 'started',
            'subscription_payment' => 'paid',
            'driver_checklist' => 'submitted',
            'child_trip_pin' => 'pin_generated',
            'driver_vehicle_history', 'role_permission' => 'assigned',
            'device_token' => 'registered',
            'otp', 'login_otp' => 'otp_created',
            default => null,
        };
        if ($special) $actions[] = $special;
        $origin = DB::table($table.' as origin')->selectRaw('1')
            ->whereColumn('origin.'.$module.'_id', $table.'.'.$module.'_id')
            ->whereColumn('origin.id', '<', $table.'.id')
            ->whereIn('origin.action', $actions)->whereNull('origin.old_values')
            ->whereIn('origin.source', $mobile)
            ->whereIn('origin.performed_by_type', $role ? [$role] : ['driver', 'parent']);

        if ($role === null) {
            return $query->whereNotIn('source', $mobile)
                ->where(fn ($q) => $q->whereNotIn('source', $panels)->orWhereNotExists($origin));
        }
        return $query->where(function ($q) use ($mobile, $panels, $role, $origin) {
            $q->where(fn ($direct) => $direct->whereIn('source', $mobile)->where('performed_by_type', $role))
                ->orWhere(fn ($followUp) => $followUp->whereIn('source', $panels)->whereExists($origin));
        });
    }

    public function module(Request $request, string $module)
    {
        try {
            abort_unless($request->user()?->isAdmin(), 403);
            abort_unless(in_array($module, array_merge(...array_values(LogModules::ACTIVITY)), true), 404);

            $pageSizes = self::PAGE_SIZES;
            $perPage = $request->integer('per_page', 25);
            if (!in_array($perPage, $pageSizes, true)) {
                $perPage = 25;
            }
            $page = max(1, $request->integer('page', 1));
            $role = LogModules::APP_ROLES[$module] ?? null;
            $sources = $role ? [] : ['Admin Panel', 'School Panel', 'System'];
            $filters = array_filter($request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
                'source' => $role ? ['exclude'] : ['nullable', 'string', Rule::in($sources)],
            ]));
            $section = $request->query('section');
            abort_if($section !== null && (!is_string($section) || !isset(LogModules::APP_SECTIONS[$module][$section])), 404);
            $filter = LogModules::APP_SECTIONS[$module][$section] ?? null;
            if ($role === null) {
                $query = $this->activityRows($module, null, $filters);
            } else {
                $union = null;
                foreach (LogModules::appSources($module, $section) as $source => $actions) {
                    $rows = $this->activityRows($source, $role, $filters);
                    if (isset($actions['only'])) $rows->whereIn('action', $actions['only']);
                    if (isset($actions['except'])) $rows->whereNotIn('action', $actions['except']);
                    $union = $union ? $union->unionAll($rows) : $rows;
                }
                $query = DB::query()->fromSub($union, 'app_activity');
            }
            $records = $query->orderByDesc('created_at')->orderByDesc('id')
                ->orderBy('record_module')
                ->paginate($perPage, ['*'], 'page', $page);
            $total = $records->total();
            // Audit rows store the login ID. Resolve school actors once per page.
            $schoolUsers = $records->getCollection()->where('performed_by_type', 'school')
                ->pluck('performed_by')->filter()->unique();
            $schoolIds = $schoolUsers->isEmpty() ? [] : DB::table('schools')
                ->whereIn('user_id', $schoolUsers)
                ->groupBy('user_id')->havingRaw('COUNT(*) = 1')
                ->selectRaw('user_id, MIN(id) AS school_id')
                ->pluck('school_id', 'user_id')->all();
            $driverUsers = $records->getCollection()->where('performed_by_type', 'driver')
                ->pluck('performed_by')->filter()->unique();
            $driverIds = $driverUsers->isEmpty() ? [] : DB::table('drivers')
                ->whereIn('login_user_id', $driverUsers)
                ->groupBy('login_user_id')->havingRaw('COUNT(*) = 1')
                ->selectRaw('login_user_id, MIN(id) AS driver_id')
                ->pluck('driver_id', 'login_user_id')->all();
            $title = LogModules::activityLabel($module).($filter ? ' – '.$filter[0] : '');

            return response()->view('admin_layout.module-activity', compact(
                'module', 'section', 'title', 'records', 'pageSizes', 'perPage', 'page', 'total', 'schoolIds', 'driverIds',
                'filters', 'sources'
            ))->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $error) {
            report($error);
            throw $error;
        }
    }

    public function index(Request $request)
    {
        try {
            abort_unless($request->user()?->isAdmin(), 403);
            $filters = array_filter($request->validate([
                'from' => ['nullable', 'date_format:Y-m-d'],
                'to' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('from'), 'after_or_equal:from')],
                'module' => ['nullable', 'string', 'max:100'],
                'level' => ['nullable', 'string', Rule::in(self::LEVELS)],
                'source' => ['nullable', 'string', Rule::in(self::SOURCES)],
            ]), fn ($value) => $value !== null && $value !== '');
            $zone = new \DateTimeZone('Asia/Kolkata');
            $fileZone = new \DateTimeZone(date_default_timezone_get());
            $firstFile = isset($filters['from'])
                ? (new \DateTimeImmutable($filters['from'], $zone))->setTimezone($fileZone)->format('Y-m-d') : null;
            $lastFile = isset($filters['to'])
                ? (new \DateTimeImmutable($filters['to'].' 23:59:59', $zone))->setTimezone($fileZone)->format('Y-m-d') : null;
            $files = [];
            foreach (glob(storage_path('logs/laravel-*.log')) ?: [] as $path) {
                if (!is_link($path) && is_file($path) && preg_match('/^laravel-(\d{4}-\d\d-\d\d)\.log$/D', basename($path), $match)) {
                    $files[$match[1]] = $path;
                }
            }
            krsort($files);
            $page = max(1, $request->integer('page', 1));
            $perPage = $request->integer('per_page', 25);
            if (!in_array($perPage, self::PAGE_SIZES, true)) {
                $perPage = 25;
            }
            $entries = [];
            $skip = ($page - 1) * $perPage;
            $total = 0;
            $unavailable = false;
            foreach ($files as $day => $path) {
                if (($firstFile && $day < $firstFile) || ($lastFile && $day > $lastFile)) {
                    continue;
                }
                try {
                    [$records, $matched] = $this->readPage($path, $skip, $perPage - count($entries), $filters);
                    $total += $matched;
                    $skip = max(0, $skip - $matched);
                    array_push($entries, ...$records);
                } catch (\RuntimeException | \ErrorException $error) {
                    report($error);
                    $unavailable = true;
                }
            }
            abort_if($page > 1 && !$entries && !$unavailable, 404);

            $partial = $request->header('X-Log-Entries') === '1';
            $view = $partial ? 'admin_layout.log-entries' : 'admin_layout.activity-log';
            $pageSizes = self::PAGE_SIZES;
            $data = compact('entries', 'page', 'perPage', 'pageSizes', 'total', 'unavailable', 'filters');
            if (!$partial) {
                $data['modules'] = LogModules::options([...array_column($entries, 'module'), $filters['module'] ?? null]);
                $data['levels'] = self::LEVELS;
                $data['sources'] = self::SOURCES;
            }
            return response()->view($view, $data)
                ->header('Cache-Control', 'private, no-store')
                ->header('X-Log-Entries', $partial ? '1' : '0');
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }

    private function readPage(string $path, int $skip, int $limit, array $filters = []): array
    {
        try {
            // Group matching metadata within one second before counting or paging.
            // Cache byte ranges only, never error text or traces.
            $file = new SplFileObject($path, 'rb');
            $stat = $file->fstat();
            $cacheable = !$filters && $stat && $stat['size'] >= 262144;
            $key = 'log-tail-v3:'.sha1($path);
            $signature = $stat ? [$stat['ino'], $stat['size'], $stat['mtime']] : null;
            $tail = $cacheable ? Cache::store('file')->get($key) : null;
            if ($tail && $tail['signature'] === $signature &&
                (!$limit || $skip >= $tail['total'] || $skip + $limit <= 100)) {
                $groups = $tail['groups'];
                $total = $tail['total'];
            } else {
                $groups = [];
                $seen = [];
                $second = $begin = $digest = null;
                $inTrace = false;
                $historicalWarning = false;
                while (true) {
                    $offset = $file->ftell();
                    $line = $file->fgets();
                    $end = $line === '' && $file->eof();
                    if ($end || preg_match(self::HEADER, $line, $match)) {
                        if ($begin !== null) {
                            $hash = hash_final($digest);
                            $index = $seen[$hash] ??= count($groups);
                            $groups[$index][] = [$begin, $offset - $begin];
                        }
                        if ($end) break;
                        if ($second !== $match[1]) $seen = [];
                        $second = $match[1];
                        $historicalWarning = $match[3] === 'WARNING' && $second <= self::SUBSCRIPTION_WARNING_CUTOFF;
                        $begin = $offset;
                        $digest = hash_init('sha256');
                        $inTrace = false;
                    }
                    if ($historicalWarning && !$inTrace &&
                        strcasecmp(trim($line), 'Message: Childsubscription Current failed - HTTP 401') === 0) {
                        $begin = $digest = null;
                        continue;
                    }
                    if (str_starts_with($line, 'Stack Trace:')) $inTrace = true;
                    if ($digest && !$inTrace && trim($line) !== '') hash_update($digest, $line);
                }
                $total = count($groups);
                if ($cacheable && $file->ftell() === $stat['size']) {
                    rescue(fn () => Cache::store('file')->put($key, [
                        'signature' => $signature, 'total' => $total,
                        'groups' => array_slice($groups, -100),
                    ], 3600), false, false);
                }
            }
            $entries = [];
            $matched = 0;
            $zone = new \DateTimeZone('Asia/Kolkata');
            $moduleFilter = Str::lower(Str::headline($filters['module'] ?? ''));
            // Without filters the header index already gives the exact count.
            $start = count($groups) - 1 - ($filters ? 0 : $skip);
            for ($i = $start; $i >= 0; $i--) {
                if (!$filters && count($entries) >= $limit) {
                    break;
                }
                [$offset, $size] = $groups[$i][0];
                $file->fseek($offset);
                $record = $file->fread(min($size, 65536));
                if (!preg_match(self::HEADER, $record, $header)) {
                    continue;
                }
                $body = trim(substr($record, strlen($header[0])));
                $parts = explode("\n", preg_replace('/^Message:\s*/', '', $body), 2);
                $timestamp = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $header[1]);
                if (!$timestamp) {
                    continue;
                }
                $local = $timestamp->setTimezone($zone);
                $day = $local->format('Y-m-d');
                if ((isset($filters['from']) && $day < $filters['from']) ||
                    (isset($filters['to']) && $day > $filters['to']) ||
                    (isset($filters['level']) && $header[3] !== $filters['level'])) {
                    continue;
                }
                $details = trim($parts[1] ?? '');
                preg_match('/^Source: ([^\r\n]+)/m', $details, $source);
                preg_match('/^Actor Type:\h*(parent|driver|school)\h*\r?$/mi', $details, $actor);
                $side = match (true) {
                    in_array($source[1] ?? '', self::SOURCES, true) && str_starts_with($source[1], 'Mobile Panel -') => $source[1],
                    $header[2] === 'node',
                    in_array($source[1] ?? '', ['Mobile App', 'Flutter device report', 'Node.js API', 'Mobile API (Laravel)'], true),
                    (bool) preg_match('~^Request URL: (?:https?://[^/]+)?/api/(mobile|mobile-auth|subscriptions)/~m', $details) => $this->mobileErrorSource($details, $actor[1] ?? null),
                    ($source[1] ?? '') === 'School Panel',
                    (bool) preg_match('~^Request URL: /\{schoolSlug\}(/|\r?$)~m', $details) => 'School Panel',
                    ($source[1] ?? '') === 'Admin Panel',
                    (bool) preg_match('~^Request URL: /(admin|cms)/~m', $details) => LogModules::activitySource('Admin Panel', $actor[1] ?? null),
                    in_array($source[1] ?? '', ['Laravel', 'System', 'System (Laravel)'], true) => 'System (Laravel)',
                    default => null,
                };
                $side ??= 'Unknown';
                if (isset($filters['source']) && $side !== $filters['source']) {
                    continue;
                }
                preg_match('/^Module: ([^\r\n]+)/m', $details, $moduleField);
                preg_match('/^Controller: ([^\r\n]+)/m', $details, $controllerField);
                $name = trim($moduleField[1] ?? $controllerField[1] ?? '');
                $module = $name === 'N/A' ? '' : Str::headline(Str::replaceEnd('Controller', '', $name));
                if ($moduleFilter !== '' && Str::lower($module) !== $moduleFilter) {
                    continue;
                }
                if ($filters && (++$matched <= $skip || count($entries) >= $limit)) {
                    continue;
                }
                $traces = [];
                foreach ($groups[$i] as $n => [$startOffset, $length]) {
                    if ($n === 0) continue;
                    $file->fseek($startOffset);
                    $copy = $file->fread(min($length, 65536));
                    $trace = trim(explode('Stack Trace:', $copy, 2)[1] ?? '');
                    if ($trace !== '' && !str_contains($details, $trace)) $traces[$trace] = true;
                }
                $entries[] = [
                    'additional_traces' => array_keys($traces),
                    'module' => $module,
                    'side' => $side,
                    'date' => $local->format('d M Y'), 'time' => $local->format('h:i:s A'), 'level' => $header[3],
                    'message' => trim($parts[0]), 'details' => $details,
                    'truncated' => $size > 65536,
                ];
            }

            return [$entries, $filters ? $matched : $total];
        } catch (\Throwable $controllerError) {
            report($controllerError);
            throw $controllerError;
        }
    }
}
