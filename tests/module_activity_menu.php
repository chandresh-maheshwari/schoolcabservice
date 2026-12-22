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
    'child', 'subscription_payment'];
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
}
$row = ['action' => 'created', 'source' => 'admin_panel', 'performed_by_type' => 'admin'];
foreach (range(1, 11) as $id) {
    DB::table('driver_logs')->insert($row + ['driver_id' => $id, 'message' => "<event-$id>"]);
}
checkActivity(str_contains($get('driver'), '&lt;event-11&gt;'), 'Latest escaped message');
checkActivity(str_contains($get('driver', 2), '&lt;event-1&gt;'), 'Second page');
checkActivity(!str_contains($get('child'), '&lt;event-'), 'Module isolation');
echo count($modules)." module pages passed\n";

$secondPage = $get('driver', 2);
checkActivity((bool) preg_match('~<th>Sr\. No\.</th>\s*<th>Action</th>\s*<th>Message</th>\s*<th>Performed by</th>\s*<th>Source</th>\s*<th>Date &amp; Time</th>~', $secondPage), 'Activity column order');
checkActivity((bool) preg_match('~<tbody>\s*<tr>\s*<td>11</td>~', $secondPage), 'Continuous row numbering');
