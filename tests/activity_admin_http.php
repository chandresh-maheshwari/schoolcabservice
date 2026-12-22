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
foreach ($modules as $module) {
    $request = Request::create(route('activityLog.module', $module));
    $response = $kernel->handle($request);
    checkActivity($response->status()===200, $module.' HTTP '.$response->status());
    if ($module==='child') {
        foreach (['Child picked up','driver #12','Mobile App','12:30:00 PM'] as $expected) {
            checkActivity(str_contains($response->getContent(), $expected), 'Missing '.$expected);
        }
    }
}
$blocked = $kernel->handle(Request::create(route('activityLog.module', 'trip')));
checkActivity($blocked->status()===404, 'Trip menu access');
echo "Admin HTTP, mobile activity display, IST and restricted modules passed\n";
