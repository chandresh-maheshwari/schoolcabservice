<?php

// Isolated database: does not modify application records.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['logging.default' => 'stderr', 'database.default' => 'sqlite', 'database.connections.sqlite' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
]]);
$db = Illuminate\Support\Facades\DB::connection();
// Model observers write activity as soon as the first fixture is created.
(require dirname(__DIR__, 2).'/database/migrations/2026_12_21_000137_create_route_logs_table.php')->up();
(require dirname(__DIR__, 2).'/database/migrations/2026_12_21_000103_create_child_logs_table.php')->up();
(require dirname(__DIR__, 2).'/database/migrations/2026_12_21_000143_create_stop_pickup_logs_table.php')->up();
$db->statement('CREATE TABLE routes (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER, name TEXT, route_json TEXT, deleted INTEGER)');
$db->statement('CREATE TABLE stops_pickup (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER, route_id INTEGER, pickup_name TEXT, stop_name TEXT, latitude REAL, longitude REAL, sequence_order INTEGER, status INTEGER, deleted INTEGER, created_at TEXT, updated_at TEXT)');
$user = new class extends App\Models\User {
    public function isAdmin(): bool { return true; }
    public function isSchool(): bool { return false; }
};
$user->id = 1;
Illuminate\Support\Facades\Auth::setUser($user);
$request = Illuminate\Http\Request::create('/child');
$app->instance('request', $request);
$route = App\Models\Route::create([
    'id' => 1, 'user_id' => 1, 'school_id' => 10, 'name' => 'Route', 'deleted' => 0,
    'route_json' => ['pickup_points' => [
        ['name' => 'Active pickup', 'lat' => 23, 'lng' => 72],
        ['name' => 'Inactive pickup', 'lat' => 24, 'lng' => 73],
    ], 'end_point' => ['name' => 'Stop', 'lat' => 25, 'lng' => 74]],
]);
foreach ([1 => 1, 2 => 0] as $id => $status) {
    $db->table('stops_pickup')->insert([
        'id' => $id, 'user_id' => 1, 'school_id' => 10, 'route_id' => $route->id,
        'pickup_name' => $id === 1 ? 'Active pickup' : 'Inactive pickup',
        'stop_name' => 'Stop', 'latitude' => 22 + $id, 'longitude' => 71 + $id,
        'status' => $status, 'deleted' => 0, 'sequence_order' => $id,
    ]);
}
$invoke = static function ($controller, $method, $request) {
    return (new ReflectionMethod($controller, $method))->invoke($controller, $request);
};
$child = new App\Http\Controllers\ChildController();
foreach ([[$child, 'getAccessibleStopPickupOptions'],
    [new App\Http\Controllers\ParentController(), 'getAccessibleStopPickupOptionsForChildFlow']] as [$controller, $method]) {
    $options = $invoke($controller, $method, $request);
    if ($options->pluck('id')->all() !== [1]) {
        throw new RuntimeException('Only active pickup must be offered.');
    }
    if ((int) $db->table('stops_pickup')->where('id', 1)->value('status') !== 1) {
        throw new RuntimeException('Opening a child form must preserve active status.');
    }
}
$request->merge(['route_id' => $route->id, 'pickup_name' => '1', 'stop_name' => '1']);
$invoke($child, 'ensureAccessibleTransportSelections', $request);
$db->statement('CREATE TABLE children (id INTEGER PRIMARY KEY, school_id INTEGER, child_name TEXT,
    pickup_name TEXT, stop_name TEXT, route_id INTEGER, gender TEXT, date_of_birth TEXT, class TEXT,
    section TEXT, home_address TEXT, child_aadhaar_number TEXT, image TEXT, child_adhaar_card_image TEXT,
    child_adhaar_card_back_image TEXT, deleted INTEGER, created_at TEXT, updated_at TEXT)');
$db->table('children')->insert(['id' => 7, 'school_id' => 10, 'child_name' => 'Before',
    'deleted' => 0, 'child_adhaar_card_back_image' => 'existing.jpg']);
$request->merge(['school_id' => '10', 'child_name' => 'After', 'gender' => 'Male',
    'date_of_birth' => '15/01/2017', 'class' => 'Junior']);
$result = $child->update($request, 7)->getData(true);
$saved = $db->table('children')->find(7);
if (!$result['success'] || $saved->child_name !== 'After' || $saved->child_adhaar_card_back_image !== 'existing.jpg') {
    throw new RuntimeException('Child update without replacing documents failed: '.$result['message']);
}
if ($db->table('route_logs')->pluck('action')->all() !== ['created']
    || $db->table('child_logs')->pluck('action')->all() !== ['assigned']) {
    throw new RuntimeException('Missing initial route or child activity.');
}
$db->table('children')->where('id', 7)->update(['image' => 'old.png']);
$originalPublic = public_path();
$tmp = sys_get_temp_dir().'/child-replacement-'.bin2hex(random_bytes(8));
$app->usePublicPath($tmp);
try {
    $edit = Illuminate\Http\Request::create('/child/7', 'POST', $request->all());
    $edit->merge(['child_name' => 'Edited with photo', 'date_of_birth' => '15/01/2017']);
    $edit->files->set('image', Illuminate\Http\UploadedFile::fake()->createWithContent('photo.png',
        base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=')));
    $result = $child->update($edit, 7)->getData(true);
    if (!$result['success'] || $db->table('child_logs')->orderBy('id')->pluck('action')->all() !== ['assigned', 'document_replaced']
        || $db->table('children')->find(7)->child_name !== 'Edited with photo') {
        throw new RuntimeException('Expected one child replacement entry: '.$result['message']);
    }
    echo "PASS: One child edit with a replacement photo writes one activity.\n";
} finally {
    $app->usePublicPath($originalPublic);
    unset($edit);
    gc_collect_cycles();
    foreach (glob($tmp.'/storage/child/*') as $file) unlink($file);
    foreach ([$tmp.'/storage/child', $tmp.'/storage', $tmp] as $dir) if (is_dir($dir)) rmdir($dir);
}
$db->table('children')->insert(['id' => 8, 'school_id' => 11, 'deleted' => 1]);
$schoolRequest = clone $request;
$schoolRequest->attributes->set('current_school', (object) ['id' => 11]);
foreach ([7, 8] as $blockedId) {
    try {
        $child->update($schoolRequest, 'school', $blockedId);
        throw new RuntimeException('Another school’s child or a deleted child was accessible.');
    } catch (Illuminate\Database\Eloquent\ModelNotFoundException $expected) {
        // Neither record should be editable by this school.
    }
}
foreach (['pickup_name', 'stop_name'] as $field) {
    $request->merge(['pickup_name' => '1', 'stop_name' => '1', $field => '2']);
    try {
        $invoke($child, 'ensureAccessibleTransportSelections', $request);
        throw new RuntimeException('Inactive submitted point must be rejected.');
    } catch (Illuminate\Validation\ValidationException $expected) {
        if (!isset($expected->errors()[$field])) throw $expected;
    }
}
$db->table('stops_pickup')->update(['status' => 0]);
$request->replace(['route_id' => $route->id]);
try {
    $invoke($child, 'fillRouteTransportSelections', $request);
    throw new RuntimeException('Fallback must not select or create an inactive point.');
} catch (Illuminate\Validation\ValidationException $expected) {
    if ($db->table('stops_pickup')->count() !== 2) throw new RuntimeException('Unexpected fallback point created.');
}
echo "PASS: child and parent popup offer active points only, preserve status, reject inactive submissions and fallback.\n";

foreach ([[$child, 'getAccessibleStopPickupOptions'],
    [new App\Http\Controllers\ParentController(), 'getAccessibleStopPickupOptionsForChildFlow']] as [$controller, $method]) {
    $db->table('stops_pickup')->delete();
    $invoke($controller, $method, $request);
    if ($db->table('stops_pickup')->count() !== 2 || $db->table('stop_pickup_logs')->exists()) {
        throw new RuntimeException('Dropdown sync must populate points without manual activity logs.');
    }
}
App\Models\StopPickup::create(['pickup_name' => 'Manual', 'route_id' => 1, 'status' => 1]);
if ($db->table('stop_pickup_logs')->pluck('action')->all() !== ['created']) {
    throw new RuntimeException('Manual pickup creation should be recorded exactly once.');
}
echo "PASS: Only manual pickup creation is logged.\n";
