<?php
require __DIR__.'/module_activity_menu.php';

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

DB::table('child_logs')->insert([
    'child_id'=>8, 'action'=>'picked_up', 'message'=>'Child picked up',
    'source'=>'Mobile App', 'performed_by'=>12, 'performed_by_type'=>'driver',
    'created_at'=>'2026-12-21 07:00:00',
]);
$kernel = app(Illuminate\Contracts\Http\Kernel::class);
DB::statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, user_id INTEGER)');
DB::table('schools')->insert(['id' => 42, 'user_id' => 199]);
DB::table('drivers')->insert([['id'=>916,'login_user_id'=>915],['id'=>13,'login_user_id'=>12]]);
foreach ($modules as $module) {
    $role = in_array($module, ['driver', 'emergency_incident', 'trip', 'driver_checklist'], true)
        ? 'driver' : 'parent';
    $action = match ($module) {
        'emergency_incident' => 'reported',
        'subscription_payment' => 'paid',
        default => 'created',
    };
    DB::table($module.'_logs')->insert([
        $module.'_id' => 818, 'action' => $action, 'message' => 'App event '.$module,
        'source' => 'Mobile App', 'performed_by' => 915, 'performed_by_type' => $role,
        'created_at' => '2029-01-01 00:00:00',
    ]);
    DB::table($module.'_logs')->insert([
        $module.'_id' => 42, 'action' => 'updated', 'message' => 'School edit',
        'source' => 'School Panel', 'performed_by' => 199, 'performed_by_type' => 'school',
        'created_at' => '2030-01-01 00:00:00',
    ]);
    $request = Request::create(route('activityLog.module', $module));
    $response = $kernel->handle($request);
    checkActivity($response->status()===200, $module.' HTTP '.$response->status());
    checkActivity(!str_contains($response->getContent(), 'App event '.$module), $module.' mobile leak');
    checkActivity(str_contains($response->getContent(), 'school #42')
        && !str_contains($response->getContent(), 'school #199'), $module.' school actor');

    $section = match ($module) {
        'parent', 'driver' => 'profile',
        'emergency_incident' => 'emergency',
        'child' => 'child', 'stop_pickup' => 'pickup_stop',
        'subscription_payment' => 'payment',
        'rating' => 'feedback',
        default => 'other',
    };
    $url = route('activityLog.module', ['module' => $role.'_app', 'section' => $section]);
    $appPage = $kernel->handle(Request::create($url));
    checkActivity($appPage->status() === 200, $module.' app HTTP '.$appPage->status());
    foreach (['#818 App event '.$module.'.', $role === 'driver' ? 'driver #916' : 'parent #915',
        'Mobile Panel - '.ucfirst($role)] as $expected) {
        checkActivity(str_contains($appPage->getContent(), $expected), $module.' missing '.$expected);
    }
}
$pickup = $kernel->handle(Request::create(route('activityLog.module', ['module'=>'driver_app','section'=>'pickup_drop'])));
foreach (['Child #8 picked up.', 'driver #13', 'Mobile Panel - Driver', '12:30:00 PM'] as $expected) {
    checkActivity(str_contains($pickup->getContent(), $expected), 'Missing '.$expected);
}
$blocked = $kernel->handle(Request::create(route('activityLog.module', 'personal_access_token')));
checkActivity($blocked->status()===404, 'Internal token logs must stay private');
echo "Admin HTTP, mobile activity display, IST and restricted modules passed\n";

$filtered = function ($module, $params) use ($kernel) {
    $response = $kernel->handle(Request::create(route('activityLog.module', $module), 'GET', $params));
    checkActivity($response->status() === 200, 'Filter request failed: '.$module);
    return $response->getContent();
};
$date = ['from' => '2031-01-02', 'to' => '2031-01-02'];
foreach (['2031-01-01 18:29:59', '2031-01-01 18:30:00', '2031-01-02 18:29:59', '2031-01-02 18:30:00'] as $n => $at) {
    DB::table('child_logs')->insert([
        'child_id'=>900+$n, 'action'=>'updated', 'message'=>'boundary-'.$n,
        'performed_by_type'=>'admin', 'source'=>'Admin Panel', 'created_at'=>$at,
    ]);
}
$view = $filtered('child', $date + ['source'=>'Admin Panel']);
checkActivity(str_contains($view, 'id="source-field"'), 'Module source filter missing');
foreach (range(0, 3) as $n) {
    checkActivity(str_contains($view, 'boundary-'.$n) === in_array($n, [1,2]), 'IST boundary '.$n);
}
checkActivity(str_contains($filtered('child', ['source'=>'School Panel']), 'School edit'), 'School source');
foreach (['driver_app'=>['driver','profile'], 'parent_app'=>['child','child']] as $appKey => [$entity,$section]) {
    foreach (range(1, 11) as $n) {
        DB::table($entity.'_logs')->insert([
            $entity.'_id'=>818, 'action'=>'updated', 'message'=>'panel-change-'.$n,
            'performed_by_type'=>'admin', 'source'=>'admin_panel', 'created_at'=>'2031-01-02 01:00:00',
        ]);
    }
    $params = $date + ['source'=>'Admin Panel', 'per_page'=>10, 'section'=>$section];
    $first = $filtered($appKey, $params);
    checkActivity(str_contains($first, 'panel-change-11.') && str_contains($first, 'page=2')
        && str_contains($first, 'name="section" value="'.$section.'"'), 'Filtered pagination '.$appKey);
    checkActivity(str_contains($filtered($appKey, $params + ['page'=>2]), 'panel-change-1.'), 'Filtered page two');
    $direct = $filtered($appKey, ['section'=>$section, 'source'=>'Mobile Panel - '.($entity === 'child' ? 'Parent' : 'Driver')]);
    checkActivity(!str_contains($direct, 'id="source-field"') && !str_contains($direct, 'name="source"')
        && str_contains($direct, 'name="from"') && str_contains($direct, 'name="to"')
        && str_contains($direct, 'App event '.$entity) && str_contains($direct, 'panel-change-'),
        'Mobile logs should only filter by date for '.$appKey);
}
echo "Date, source and filtered pagination passed\n";
