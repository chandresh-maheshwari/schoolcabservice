<?php

use App\Http\Controllers\ActivityLogController;
use App\Support\LogModules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null, 'logging.default' => 'null', 'session.driver' => 'array']);
$user = new class extends App\Models\User {
    public function isAdmin(): bool { return true; }
    public function isSchool(): bool { return false; }
    public function isSuperAdmin(): bool { return true; }
};
$user->id = 1;
Illuminate\Support\Facades\Auth::setUser($user);
view()->share('errors', new Illuminate\Support\ViewErrorBag);

function checkActivity(bool $ok, string $reason): void
{
    if (!$ok) {
        fwrite(STDERR, $reason.PHP_EOL);
        exit(1);
    }
}

$tables = [];
foreach (glob(__DIR__.'/../database/migrations/2026_12_21_*_create_*_logs_table.php') as $file) {
    (require $file)->up();
    $tables[] = explode('_create_', basename($file, '_logs_table.php'), 2)[1];
}
$modules = array_diff(array_merge(...array_values(LogModules::ACTIVITY)), array_keys(LogModules::APP_ROLES));
$expected = ['vehicle_type', 'vehicle', 'driver', 'school', 'route', 'package_detail',
    'emergency_type', 'emergency_incident', 'rating', 'stop_pickup', 'driver_vehicle_history',
    'child', 'parent', 'subscription_payment'];
sort($expected);
sort($modules);
checkActivity($expected === $modules && !array_diff($modules, $tables), 'Menu does not match migrations');

$get = function ($module, $page = 1, $admin = true, $section = null) use ($user) {
    $request = Request::create('/', 'GET', ['page' => $page, 'per_page' => 10, 'section' => $section]);
    $request->setUserResolver(fn () => $admin ? $user : null);
    return (new ActivityLogController)->module($request, $module)->getContent();
};
foreach (['driver' => 403, 'invalid' => 404, 'role_permission' => 404] as $module => $status) {
    try {
        $get($module, 1, $status !== 403);
        checkActivity(false, 'Unexpected access');
    } catch (HttpException $e) {
        checkActivity($e->getStatusCode() === $status, 'Unexpected status');
    }
}
$html = $get('child');
checkActivity(!str_contains($html, '<h6>All Activity</h6>'), 'Unexpected combined app menu link');
checkActivity(str_contains($html, 'aria-label="Switch activity module"'), 'Module dropdown missing');
foreach (array_diff($tables, $modules) as $hidden) {
    checkActivity(!str_contains($html, route('activityLog.module', $hidden).'"'), 'Unexpected link '.$hidden);
    checkActivity(!str_contains($html, route('activityLog.module', $hidden).'?'), 'Unexpected option '.$hidden);
}
foreach (['driver_app', 'parent_app'] as $appLog) {
    checkActivity(!str_contains($get($appLog), 'aria-label="Switch activity module"'), 'Unexpected dropdown for '.$appLog);
    checkActivity(str_contains($html, '<h6>'.LogModules::menuLabel($appLog).'</h6>'), 'Missing '.$appLog);
    checkActivity(str_contains($get($appLog), 'No activity recorded for'), 'Empty '.$appLog);
}
foreach ($modules as $module) {
    checkActivity(str_contains($html, '<h6>'.LogModules::activityLabel($module).' Log</h6>'), 'Missing log label '.$module);
    checkActivity(str_contains($html, 'href="'.route('activityLog.module', $module).'"'), 'Missing '.$module);
    checkActivity(str_contains($get($module), 'No activity recorded for'), 'Empty '.$module);
    DB::beginTransaction();
    $label = LogModules::activityLabel($module);
    $name = Illuminate\Support\Str::headline($module);
    $actions = ['created', 'updated', 'activated', 'deactivated', 'deleted'];
    foreach ($actions as $index => $action) {
        $id = 64 + $index;
        DB::table($module.'_logs')->insert([
            $module.'_id' => $id, 'action' => $action, 'source' => 'Admin Panel',
            'message' => "$name $action ($label ID #$id)",
            'new_values' => $action === 'deleted' ? '{"deleted":1}' : null,
            'performed_by_type' => 'admin', 'performed_by' => 201,
        ]);
    }
    $page = $get($module);
    foreach ($actions as $index => $action) {
        $detail = $action === 'deleted' ? 'soft deleted' : $action;
        $expected = $name.' #'.(64 + $index).' '.$detail.'.';
        checkActivity(str_contains($page, '<td class="activity-message">'.$expected.'</td>'),
            'Missing message: '.$expected);
    }
    checkActivity(substr_count($page, 'admin #201') === count($actions), 'Actor mismatch for '.$module);
    DB::rollBack();
}
$row = ['action' => 'created', 'source' => 'admin_panel', 'performed_by_type' => 'admin'];
foreach (range(1, 11) as $id) {
    DB::table('driver_logs')->insert($row + ['driver_id' => $id, 'message' => "<event-$id>"]);
}
checkActivity(str_contains($get('driver'), '&lt;event-11&gt;'), 'Latest escaped message');
checkActivity(str_contains($get('driver', 2), '&lt;event-1&gt;'), 'Second page');
checkActivity(!str_contains($get('child'), '&lt;event-'), 'Module isolation');
DB::statement('CREATE TABLE drivers (id INTEGER PRIMARY KEY, login_user_id INTEGER)');
DB::table('drivers')->insert(['id' => 83, 'login_user_id' => 200]);
$mobileDriver = ['action' => 'updated', 'driver_id' => 12, 'performed_by_type' => 'driver',
    'performed_by' => 200, 'source' => 'Mobile App'];
foreach (['driver_name', 'stops_json,driver_phone', null] as $index => $fields) {
    DB::table('driver_logs')->insert($mobileDriver + ['message' => 'Real edit '.$index,
        'new_values' => $fields ? json_encode(['changed_fields' => $fields]) : null]);
}
foreach (['stops_json', 'last_completed_stop_index', 'stops_json,last_completed_stop_index'] as $fields) {
    DB::table('driver_logs')->insert($mobileDriver + ['message' => 'Trip snapshot',
        'new_values' => json_encode(['changed_fields' => $fields])]);
}
$driverPage = $get('driver_app');
checkActivity(!str_contains($get('driver'), 'Real edit'), 'Mobile driver edit in module');
checkActivity(str_contains($driverPage, 'Driver #12 Real edit'), 'Driver ID in message');
checkActivity(str_contains($driverPage, 'driver #83') && !str_contains($driverPage, 'driver #200'),
    'Show the acting driver ID independently of the affected record and login ID');
checkActivity(!str_contains($driverPage, 'Trip snapshot') && substr_count($driverPage, 'Real edit') === 3
    && !str_contains($driverPage, '&lt;event-'), 'Filter only driver trip snapshots before pagination');
echo count($modules)." module pages passed\n";

$secondPage = $get('driver', 2);
checkActivity((bool) preg_match('~<th>Sr\. No\.</th>\s*<th>Action</th>\s*<th>Message</th>\s*<th>Performed by</th>\s*<th>Source</th>\s*<th>Date &amp; Time</th>~', $secondPage), 'Activity column order');
checkActivity((bool) preg_match('~<tbody>\s*<tr>\s*<td>11</td>~', $secondPage), 'Continuous row numbering');

$deleted = ['action' => 'deleted', 'source' => 'Admin Panel', 'performed_by_type' => 'admin'];
DB::table('driver_logs')->insert([
    $deleted + ['driver_id' => 20, 'message' => 'Original deletion', 'old_values' => '{"deleted":0}', 'new_values' => '{"deleted":1}'],
    $deleted + ['driver_id' => 20, 'message' => 'Duplicate cleanup', 'old_values' => '{"deleted":1}', 'new_values' => null],
    $deleted + ['driver_id' => 21, 'message' => 'Direct deletion', 'old_values' => '{"deleted":0}', 'new_values' => null],
    $deleted + ['driver_id' => 22, 'message' => 'Only historical entry', 'old_values' => '{"deleted":1}', 'new_values' => null],
]);
$history = $get('driver');
checkActivity(substr_count($history, '>Soft Delete<') === 1 && substr_count($history, 'Driver #20 soft deleted') === 1, 'Soft delete label');
checkActivity(!str_contains($history, '>Permanent Delete<') && !str_contains($history, 'Driver permanently deleted'), 'Driver cleanup visible');
foreach (['child', 'parent', 'school'] as $module) {
    DB::table($module.'_logs')->insert([
        $deleted + [$module.'_id' => 1, 'message' => 'Soft deletion', 'old_values' => '{"deleted":0}', 'new_values' => '{"deleted":1}'],
        $deleted + [$module.'_id' => 1, 'message' => 'Physical deletion', 'old_values' => '{"deleted":1}', 'new_values' => null],
    ]);
    $html = $get($module);
    checkActivity(substr_count($html, '>Soft Delete<') === 1, 'Missing soft delete for '.$module);
    checkActivity(substr_count($html, '>Permanent Delete<') === ($module === 'school' ? 1 : 0), 'Wrong permanent delete visibility for '.$module);
    checkActivity(DB::table($module.'_logs')->count() === 2, 'Audit records must remain intact');
}

DB::table('parent_logs')->insert([
    'parent_id' => 8, 'action' => 'updated', 'message' => 'Parent contact updated',
    'source' => 'Mobile App', 'performed_by_type' => 'parent', 'performed_by' => 17,
]);
$parents = $get('parent_app');
foreach (['Parent App Activity Log', 'Parent #8 contact updated.', 'parent #17', 'Mobile Panel - Parent'] as $expectedText) {
    checkActivity(str_contains($parents, $expectedText), 'Missing '.$expectedText);
}
checkActivity(!str_contains($get('child'), 'Parent #8 contact updated.'), 'Parent activity leaked into Child Log');
DB::beginTransaction();
foreach (['rating', 'child', 'leave_request', 'emergency_incident'] as $related) {
    foreach (['parent', 'driver'] as $role) {
        DB::table($related.'_logs')->insert([
            $related.'_id' => $role === 'parent' ? 64 : 65, 'action' => 'created', 'source' => 'Mobile App',
            'message' => Illuminate\Support\Str::headline($related)." created by $role", 'performed_by_type' => $role,
            'performed_by' => 201, 'created_at' => '2026-12-23 12:00:00',
        ]);
    }
}
$parents = $get('parent_app');
foreach (['rating', 'child', 'leave_request', 'emergency_incident'] as $related) {
    checkActivity(substr_count($parents, Illuminate\Support\Str::headline($related)." #64 created by parent.") === 1 &&
        !str_contains($parents, "created by driver"), 'Wrong parent feed for '.$related);
}
checkActivity(!str_contains($get('rating'), 'Rating #64 created by parent.'), 'Mobile rating in module');
DB::rollBack();

foreach (['child' => 'created', 'rating' => 'created', 'emergency_incident' => 'reported',
    'trip' => 'started', 'subscription_payment' => 'paid', 'driver_checklist' => 'submitted'] as $related => $creation) {
    DB::beginTransaction();
    $write = function ($id, $action, $role, $source, $message) use ($related) {
        DB::table($related.'_logs')->insert([
            $related.'_id' => $id, 'action' => $action, 'source' => $source, 'message' => $message,
            'performed_by_type' => $role, 'performed_by' => $role === 'driver' ? 200 : 91,
            'created_at' => '2026-12-24 12:00:00',
        ]);
    };
    $write(71, $creation, 'parent', 'Mobile App', 'parent origin');
    $write(72, $creation, 'driver', 'Mobile App', 'driver origin');
    $write(73, $creation, 'admin', 'Admin Panel', 'panel origin');
    $write(73, 'updated', 'parent', 'Mobile App', 'parent edit only');
    $write(71, 'updated', 'admin', 'Admin Panel', 'edit of parent record');
    $write(72, 'updated', 'admin', 'Admin Panel', 'edit of driver record');
    $write(73, 'updated', 'admin', 'Admin Panel', 'edit of panel record');
    $write(71, 'expired', 'system', 'System', 'automatic event');
    foreach (['parent', 'driver'] as $role) {
        $feed = $get($role.'_app');
        $other = $role === 'driver' ? 'parent' : 'driver';
        checkActivity(substr_count($feed, "edit of $role record") === 1
            && str_contains($feed, 'admin #91') && str_contains($feed, 'Admin Panel')
            && !str_contains($feed, "edit of $other record") && !str_contains($feed, 'edit of panel record')
            && !str_contains($feed, 'automatic event')
            && str_contains($feed, 'parent edit only') === ($role === 'parent'), "Wrong $role routing for $related");
    }
    if (in_array($related, $modules, true)) {
        $panel = $get($related);
        checkActivity(str_contains($panel, 'edit of panel record') && str_contains($panel, 'panel origin')
            && !str_contains($panel, 'edit of parent record') && !str_contains($panel, 'edit of driver record')
            && !str_contains($panel, 'parent edit only'), "Wrong module routing for $related");
    }
    DB::rollBack();
}
echo "Driver and parent app routing passed\n";
foreach (LogModules::APP_SECTIONS as $appKey => $sections) {
    $role = LogModules::APP_ROLES[$appKey];
    $coverage = [];
    foreach (array_keys($sections) as $key) {
        foreach (LogModules::appSources($appKey, $key) as $source => $rules) {
            $coverage[$source][] = $rules;
        }
    }
    foreach (array_keys(LogModules::appSources($appKey, null)) as $source) {
        $rules = $coverage[$source] ?? [];
        $actions = ['created', 'updated', 'deleted', 'new_action'];
        foreach ($rules as $rule) {
            $actions = array_merge($actions, $rule['only'] ?? [], $rule['except'] ?? []);
        }
        foreach (array_unique($actions) as $action) {
            $matching = array_filter($rules, fn ($rule) =>
                (!isset($rule['only']) || in_array($action, $rule['only'], true))
                && !in_array($action, $rule['except'] ?? [], true));
            checkActivity(count($matching) === 1, "Missing or duplicate $appKey section for $source/$action");
        }
    }
    foreach ($sections as $key => [$name, $sources]) {
        DB::beginTransaction();
        foreach ($sources as $source => $rules) {
            $base = [
                $source.'_id' => 78, 'action' => $rules['only'][0] ?? 'updated',
                'source' => 'Mobile App', 'performed_by_type' => $role, 'performed_by' => 200,
            ];
            DB::table($source.'_logs')->insert($base + ['message' => "selected $source"]);
            DB::table($source.'_logs')->insert(['performed_by_type' => $role === 'driver' ? 'parent' : 'driver',
                'message' => 'wrong app'] + $base);
            if ($rules) {
                DB::table($source.'_logs')->insert(['action' => $rules['except'][0] ?? 'updated',
                    'message' => 'wrong action'] + $base);
            }
        }
        $view = $get($appKey, 1, true, $key);
        checkActivity(str_contains($html, route('activityLog.module', ['module' => $appKey, 'section' => $key]))
            && str_contains($view, $name.' Activity Log') && !str_contains($view, 'wrong app')
            && !str_contains($view, 'wrong action') && !str_contains($view, 'Switch activity module')
            && str_contains($view, 'name="section" value="'.$key.'"'), 'Section mismatch: '.$appKey.'/'.$key);
        foreach (array_keys($sources) as $source) {
            checkActivity(str_contains($view, "selected $source."), 'Missing source '.$source.' in '.$key);
        }
        DB::rollBack();
    }
}
try {
    $get('driver_app', 1, true, 'feedback');
    checkActivity(false, 'Parent only section accepted on Driver App');
} catch (HttpException $e) {
    checkActivity($e->getStatusCode() === 404, 'Invalid section response');
}
echo "App module filters passed\n";

$physical = $deleted + ['message' => 'Physical deletion', 'old_values' => '{"deleted":1}',
    'new_values' => null, 'created_at' => '2026-12-22 10:51:04'];
foreach ([2, 2, 3] as $schoolId) {
    DB::table('school_logs')->insert($physical + ['school_id' => $schoolId]);
}
$schoolHistory = $get('school');
checkActivity(substr_count($schoolHistory, 'School #2 permanently deleted.') === 1 && substr_count($schoolHistory, 'School #3 permanently deleted.') === 1, 'Show one deletion per school and timestamp');
checkActivity(!str_contains($schoolHistory, 'School ID #'), 'School ID in message');
checkActivity(DB::table('school_logs')->count() === 5, 'Original school audit rows changed');

foreach (['parent', 'driver', 'unknown'] as $role) {
    DB::table('child_logs')->insert(['child_id' => 1, 'action' => 'updated', 'message' => 'Child updated',
        'source' => 'Mobile App', 'performed_by_type' => $role]);
}
checkActivity(!str_contains($get('child'), 'Child #1 updated.'), 'Mobile activity in module');
checkActivity(LogModules::activitySource('admin_panel', 'school') === 'School Panel', 'Legacy school source');
