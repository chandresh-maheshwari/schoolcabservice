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
    private const LEVELS = ['ERROR', 'WARNING', 'INFO', 'CRITICAL', 'DEBUG', 'NOTICE', 'ALERT', 'EMERGENCY'];
    private const SOURCES = ['Admin Panel', 'School Panel', 'Mobile Panel - Parent', 'Mobile Panel - Driver', 'Mobile App'];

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
            $table = $module.'_logs';
            $query = DB::table($table)
                ->select(['id', 'message', 'performed_by', 'performed_by_type', 'source', 'created_at']);
            if ($module === 'driver') {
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
            if ($module === 'school') {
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
                ->unless(in_array($module, LogModules::PERMANENT_DELETE_MODULES, true), function ($query) {
                    $query->whereNot(function ($delete) {
                        $delete->where('action', 'deleted')->whereNotNull('old_values')->whereNull('new_values')
                            ->where('source', '!=', 'Mobile App');
                    })->where('action', '!=', 'permanent_delete');
                })
                // Soft deletes retain the updated row. A physical DELETE has no after-image.
                ->selectRaw("CASE WHEN action = 'deleted' AND new_values IS NOT NULL THEN 'soft_delete'
                    WHEN action = 'deleted' AND old_values IS NOT NULL THEN 'permanent_delete'
                    ELSE action END AS action");
            if ($module === 'parent') {
                // Include existing parent actions without copying audit rows.
                $base = clone $query;
                $query->selectRaw('0 AS log_order');
                $related = [
                    'parent_profile', 'user', 'child', 'child_trip_pin', 'leave_request',
                    'booking', 'child_subscription', 'subscription_payment', 'rating',
                    'support_request', 'emergency_incident', 'emergency_contact',
                    'mobile_notification', 'stop_pickup', 'custom_route_location', 'trip',
                ];
                foreach ($related as $index => $relatedModule) {
                    $query->unionAll((clone $base)->from($relatedModule.'_logs')
                        ->where('performed_by_type', 'parent')
                        ->selectRaw(($index + 1).' AS log_order'));
                }
                $query = DB::query()->fromSub($query, 'parent_activity');
            }
            $records = $query->orderByDesc('created_at')->orderByDesc('id')
                ->when($module === 'parent', fn ($rows) => $rows->orderBy('log_order'))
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
            $title = LogModules::activityLabel($module);

            return response()->view('admin_layout.module-activity', compact(
                'module', 'title', 'records', 'pageSizes', 'perPage', 'page', 'total', 'schoolIds', 'driverIds'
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
                $data['sources'] = array_diff(self::SOURCES, ['Mobile App']);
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
            // Index record boundaries only. Stack traces belong to the preceding header.
            $file = new SplFileObject($path, 'rb');
            // Reuse the newest page and total on refresh. Never cache log text.
            $stat = $file->fstat();
            $cacheable = !$filters && $stat && $stat['size'] >= 262144;
            $key = 'log-tail-v1:'.sha1($path);
            $signature = $stat ? [$stat['ino'], $stat['size'], $stat['mtime']] : null;
            $tail = $cacheable ? Cache::store('file')->get($key) : null;
            if ($tail && $tail['signature'] === $signature &&
                (!$limit || $skip >= $tail['total'] || $skip + $limit <= 100)) {
                $offsets = $tail['offsets'];
                $total = $tail['total'];
            } else {
                $offsets = [];
                while (!$file->eof()) {
                    $offset = $file->ftell();
                    if (preg_match(self::HEADER, $file->fgets())) {
                        $offsets[] = $offset;
                    }
                }
                $total = count($offsets);
                $offsets[] = $file->ftell();
                if ($cacheable && $file->ftell() === $stat['size']) {
                    rescue(fn () => Cache::store('file')->put($key, [
                        'signature' => $signature, 'total' => $total,
                        'offsets' => array_slice($offsets, -101),
                    ], 3600), false, false);
                }
            }
            $entries = [];
            $matched = 0;
            $zone = new \DateTimeZone('Asia/Kolkata');
            $moduleFilter = Str::lower(Str::headline($filters['module'] ?? ''));
            // Without filters the header index already gives the exact count.
            $start = count($offsets) - 2 - ($filters ? 0 : $skip);
            for ($i = $start; $i >= 0; $i--) {
                if (!$filters && count($entries) >= $limit) {
                    break;
                }
                $file->fseek($offsets[$i]);
                $size = $offsets[$i + 1] - $offsets[$i];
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
                preg_match('/^Actor Type: (parent|driver|school)\r?$/mi', $details, $actor);
                $side = match (true) {
                    in_array($source[1] ?? '', self::SOURCES, true) && str_starts_with($source[1], 'Mobile Panel -') => $source[1],
                    $header[2] === 'node',
                    in_array($source[1] ?? '', ['Mobile App', 'Flutter device report', 'Node.js API', 'Mobile API (Laravel)'], true),
                    (bool) preg_match('~^Request URL: /api/(mobile|mobile-auth|subscriptions)/~m', $details) => LogModules::activitySource('Mobile App', $actor[1] ?? null),
                    ($source[1] ?? '') === 'School Panel',
                    (bool) preg_match('~^Request URL: /\{schoolSlug\}(/|\r?$)~m', $details) => 'School Panel',
                    ($source[1] ?? '') === 'Admin Panel',
                    (bool) preg_match('~^Request URL: /(admin|cms)/~m', $details) => LogModules::activitySource('Admin Panel', $actor[1] ?? null),
                    default => null,
                };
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
                $entries[] = [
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
