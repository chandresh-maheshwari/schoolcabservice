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
foreach ($modules as $module) {
    DB::table($module.'_logs')->insert([
        $module.'_id' => 42, 'action' => 'updated', 'message' => 'School edit',
        'source' => 'School Panel', 'performed_by' => 199, 'performed_by_type' => 'school',
        'created_at' => '2030-01-01 00:00:00',
    ]);
    $request = Request::create(route('activityLog.module', $module));
    $response = $kernel->handle($request);
    checkActivity($response->status()===200, $module.' HTTP '.$response->status());
    checkActivity(str_contains($response->getContent(), 'school #42')
        && !str_contains($response->getContent(), 'school #199'), $module.' school actor');
    if ($module==='child') {
        foreach (['Child picked up','driver #12','Mobile App','12:30:00 PM'] as $expected) {
            checkActivity(str_contains($response->getContent(), $expected), 'Missing '.$expected);
        }
    }
}
$blocked = $kernel->handle(Request::create(route('activityLog.module', 'trip')));
checkActivity($blocked->status()===404, 'Trip menu access');
echo "Admin HTTP, mobile activity display, IST and restricted modules passed\n";
