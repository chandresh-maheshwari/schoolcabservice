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
$modules = array_merge(...array_values(LogModules::ACTIVITY));
$expected = ['vehicle_type', 'vehicle', 'driver', 'school', 'route', 'package_detail',
    'emergency_type', 'emergency_incident', 'rating', 'stop_pickup', 'driver_vehicle_history',
    'child', 'parent', 'subscription_payment'];
sort($expected);
sort($modules);
checkActivity($expected === $modules && !array_diff($modules, $tables), 'Menu does not match migrations');

$get = function ($module, $page = 1, $admin = true) use ($user) {
    $request = Request::create('/', 'GET', ['page' => $page, 'per_page' => 10]);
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
foreach (array_diff($tables, $modules) as $hidden) {
    checkActivity(!str_contains($html, route('activityLog.module', $hidden).'"'), 'Unexpected link '.$hidden);
    checkActivity(!str_contains($html, route('activityLog.module', $hidden).'?'), 'Unexpected option '.$hidden);
}
foreach ($modules as $module) {
    checkActivity(str_contains($html, '<h6>'.LogModules::activityLabel($module).' Log</h6>'), 'Missing log label '.$module);
    checkActivity(str_contains($html, 'href="'.route('activityLog.module', $module).'"'), 'Missing '.$module);
    checkActivity(str_contains($get($module), 'No activity recorded for'), 'Empty '.$module);
    DB::beginTransaction();
    $label = LogModules::activityLabel($module);
    DB::table($module.'_logs')->insert([
        $module.'_id' => 64, 'action' => 'created', 'source' => 'Mobile App',
        'message' => "Rating created ($label ID #64)",
        'performed_by_type' => 'parent', 'performed_by' => 201,
    ]);
    $page = $get($module);
    checkActivity(str_contains($page, '<td class="activity-message">Rating created</td>')
        && str_contains($page, 'parent #201'), 'Message or actor mismatch for '.$module);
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
$driverPage = $get('driver');
checkActivity(!str_contains($driverPage, 'Driver ID #'), 'Driver ID in message');
checkActivity(str_contains($driverPage, 'driver #83') && !str_contains($driverPage, 'driver #200'),
    'Show the acting driver ID independently of the affected record and login ID');
checkActivity(!str_contains($driverPage, 'Trip snapshot') && substr_count($driverPage, 'Real edit') === 3
    && str_contains($driverPage, '&lt;event-5&gt;'), 'Filter only driver trip snapshots before pagination');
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
checkActivity(substr_count($history, '>Soft Delete<') === 1 && substr_count($history, 'Driver soft deleted') === 1, 'Soft delete label');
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
$parents = $get('parent');
foreach (['Parent Activity Log', 'Parent contact updated', 'parent #17', 'Mobile Panel - Parent'] as $expectedText) {
    checkActivity(str_contains($parents, $expectedText), 'Missing '.$expectedText);
}
checkActivity(!str_contains($get('child'), 'Parent contact updated'), 'Parent activity leaked into Child Log');
DB::beginTransaction();
foreach (['rating', 'child', 'leave_request', 'emergency_incident'] as $related) {
    foreach (['parent', 'driver'] as $role) {
        DB::table($related.'_logs')->insert([
            $related.'_id' => 64, 'action' => 'created', 'source' => 'Mobile App',
            'message' => "$role created $related", 'performed_by_type' => $role,
            'performed_by' => 201, 'created_at' => '2026-12-23 12:00:00',
        ]);
    }
}
$parents = $get('parent');
foreach (['rating', 'child', 'leave_request', 'emergency_incident'] as $related) {
    checkActivity(substr_count($parents, "parent created $related") === 1 &&
        !str_contains($parents, "driver created $related"), 'Wrong parent feed for '.$related);
}
checkActivity(str_contains($get('rating'), 'parent created rating'), 'Original rating lost');
DB::rollBack();

$physical = $deleted + ['message' => 'Physical deletion', 'old_values' => '{"deleted":1}',
    'new_values' => null, 'created_at' => '2026-12-22 10:51:04'];
foreach ([2, 2, 3] as $schoolId) {
    DB::table('school_logs')->insert($physical + ['school_id' => $schoolId]);
}
$schoolHistory = $get('school');
checkActivity(substr_count($schoolHistory, 'School permanently deleted') === 3, 'Show one deletion per school and timestamp');
checkActivity(!str_contains($schoolHistory, 'School ID #'), 'School ID in message');
checkActivity(DB::table('school_logs')->count() === 5, 'Original school audit rows changed');

foreach (['parent', 'driver', 'unknown'] as $role) {
    DB::table('child_logs')->insert(['child_id' => 1, 'action' => 'updated', 'message' => 'Child updated',
        'source' => 'Mobile App', 'performed_by_type' => $role]);
}
$mobile = $get('child');
foreach (['Mobile Panel - Parent', 'Mobile Panel - Driver', 'Mobile App'] as $label) {
    checkActivity(substr_count($mobile, '<td>'.$label.'</td>') === 1, 'Wrong source: '.$label);
}
checkActivity(LogModules::activitySource('admin_panel', 'school') === 'School Panel', 'Legacy school source');
