<?php

use App\Http\Controllers\ActivityLogController;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$root = sys_get_temp_dir().'/scb-filter-'.bin2hex(random_bytes(6));
mkdir($root.'/logs', 0700, true);
$app->useStoragePath($root);
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);

function verifyFilter(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

try {
    $old = $root.'/logs/laravel-2026-12-17.log';
    $new = $root.'/logs/laravel-2026-12-18.log';
    $meta = "Module: UserAuth\nSource: Admin Panel\n";
    file_put_contents($old, "[2026-12-17 18:29:59] local.ERROR\nMessage: before midnight\n".$meta
        ."[2026-12-17 18:30:00] local.ERROR\nMessage: midnight match\n".$meta);
    file_put_contents($new, implode('', array_map(fn ($second) => sprintf("[2026-12-18 01:00:%02d] local.ERROR\nMessage: matching entry\n", $second).$meta, range(0,24)))
        ."[2026-12-18 02:00:00] local.WARNING\nMessage: wrong level\n".$meta
        ."[2026-12-18 03:00:00] local.ERROR\nMessage: wrong module\nModule: Driver\nSource: Admin Panel\n"
        ."[2026-12-18 04:00:00] node.ERROR\nMessage: mobile entry\nModule: UserAuth\n"
        ."[2026-12-18 18:30:00] local.ERROR\nMessage: next date\n".$meta);

    $get = function (array $params) {
        $request = Request::create('/admin/activity-log/logs', 'GET', $params);
        $request->headers->set('X-Log-Entries', '1');
        $request->setUserResolver(fn () => new class {
            public function isAdmin(): bool { return true; }
        });
        return (new ActivityLogController())->index($request)->getContent();
    };
    $filters = ['from' => '2026-12-18', 'to' => '2026-12-18', 'module' => 'user auth',
        'source' => 'Admin Panel', 'level' => 'ERROR'];
    $first = $get($filters);
    verifyFilter(str_contains($first, 'Showing 1 to 25 of 26 entries'), 'Filtered total');
    $third = $get($filters + ['per_page' => 10, 'page' => 3]);
    verifyFilter(str_contains($third, 'Showing 21 to 26 of 26 entries') &&
        str_contains($third, 'per_page=10') && str_contains($third, 'midnight match'), 'Custom page size');
    $displayRange = $get(['from' => '18-12-2026', 'to' => '18-12-2026', 'page' => 2] + $filters);
    verifyFilter(str_contains($displayRange, '18-12-2026 00:00:00'), 'Display date filters and IST timestamp');
    $single = $get(['level' => 'WARNING']);
    verifyFilter(!str_contains($first, '<option value="Mobile App"'), 'Hide generic mobile source in dropdown');
    verifyFilter(str_contains($single, 'Showing 1 to 1 of 1 entries') &&
        substr_count($single, 'aria-disabled="true"') === 2, 'Single page controls');
    verifyFilter(str_contains($get(['per_page' => 10, 'page' => 4]), 'Showing 31 to 31 of 31 entries'), 'Unfiltered pagination');
    verifyFilter(substr_count($first, 'matching entry') === 25 && str_contains($first, 'page=2')
        && str_contains($first, 'level=ERROR'), 'Filtered first page');
    $second = $get($filters + ['page' => 2]);
    verifyFilter(str_contains($second, 'table-striped table-bordered') && str_contains($second, '<td>26</td>')
        && str_contains($second, 'aria-controls="log-detail-26"') && str_contains($second, 'id="log-detail-26" hidden'),
        'Error table page numbering and expandable details');
    verifyFilter(str_contains($second, 'midnight match') && !str_contains($second, 'before midnight')
        && !str_contains($second, 'matching entry'), 'IST midnight and pagination');
    verifyFilter(str_contains($get([]), 'mobile entry') && !str_contains($get([]), '>Mobile App<'), 'Unknown role stays unassigned');
    verifyFilter(str_contains($get(['level' => 'DEBUG']), 'No entries match'), 'No matches');
    verifyFilter(str_contains($get([]), 'next date'), 'Reset');
    try {
        $get(['from' => '2026-12-19', 'to' => '2026-12-18']);
        throw new RuntimeException('Invalid range accepted');
    } catch (ValidationException $e) {
        verifyFilter(isset($e->errors()['to']), 'Range validation');
    }
    file_put_contents($new, "[2026-12-18 18:31:00] local.ERROR\nMessage: school issue\nSource: Admin Panel\nRequest URL: /{schoolSlug}/drivers\n"
        ."[2026-12-18 18:32:00] node.ERROR\nMessage: parent issue\nSource: Node.js API\nActor Type: parent\n"
        ."[2026-12-18 18:33:00] local.ERROR\nMessage: driver issue\nSource: Flutter device report\nActor Type: driver\n", FILE_APPEND);
    foreach (['School Panel' => 'school issue', 'Mobile Panel - Parent' => 'parent issue', 'Mobile Panel - Driver' => 'driver issue'] as $label => $message) {
        $result = $get(['source' => $label]);
        verifyFilter(str_contains($result, $message) && str_contains($result, '>'.$label.'<') && substr_count($result, 'badge rounded-pill') === 1, $label);
    }
    file_put_contents($new, "[2026-12-18 18:34:00] local.ERROR\nMessage: parent route\nSource: Mobile App\nRequest URL: /api/mobile/children/7\n"
        ."[2026-12-18 18:35:00] node.ERROR\nMessage: driver operation\nSource: Mobile App\nOperation: trip.startTrip\n"
        ."[2026-12-18 18:36:00] local.ERROR\nMessage: role override\nSource: Mobile App\nActor Type: parent\nModule: Driver\n"
        ."[2026-12-18 18:37:00] local.ERROR\nMessage: no role\nSource: Mobile App\nModule: Auth\n", FILE_APPEND);
    $warning = "local.WARNING\nMessage: Childsubscription Current failed - HTTP 401\nSource: Mobile App\nRequest URL: /api/subscriptions/current\n";
    file_put_contents($new, "[2026-12-18 18:38:00] ".$warning, FILE_APPEND);
    verifyFilter(!str_contains($get([]), 'Childsubscription Current failed')
        && str_contains($get(['level'=>'WARNING']), 'wrong level')
        && str_contains(file_get_contents($new), 'Childsubscription Current failed'), 'Hide only historical subscription warnings in the listing');
    file_put_contents($new, "[2026-12-24 13:15:05] ".$warning, FILE_APPEND);
    $parent = $get(['source'=>'Mobile Panel - Parent']);
    $driver = $get(['source'=>'Mobile Panel - Driver']);
    verifyFilter(str_contains($parent, 'Childsubscription Current failed') && !str_contains($driver, 'Childsubscription Current failed'), 'Parent subscription warning');
    verifyFilter(str_contains($parent, 'parent route') && str_contains($parent, 'role override')
        && !str_contains($parent, 'driver operation'), 'Parent role and route');
    verifyFilter(str_contains($driver, 'driver operation') && !str_contains($driver, 'role override')
        && !str_contains($driver, 'parent route'), 'Driver operation');
    verifyFilter(!str_contains($parent.$driver, 'no role') && !str_contains($get([]), '>Mobile App<'), 'No generic mobile label');
    $dbError = "[2026-12-18 18:39:00] local.ERROR\nMessage: Connection.php failed\nSource: Laravel\nModule: Connection\nRequest URL: N/A\nStack Trace:\n";
    file_put_contents($new, $dbError."frame A\n".$dbError."frame B\n".$dbError."frame B\n", FILE_APPEND);
    $system = $get(['source' => 'System (Laravel)']);
    verifyFilter(str_contains($system, 'Showing 1 to 1 of 1 entries') && !str_contains($system, 'occurrences')
        && str_contains($system, 'frame A') && str_contains($system, 'frame B')
        && str_contains($system, '>System (Laravel)<'), 'Group matching errors and preserve distinct traces');
    config(['cache.stores.file.driver' => 'array']);
    $large = '';
    for ($i = 1; $i <= 3000; $i++) {
        $large .= "[2026-12-18 18:33:00] local.ERROR\nMessage: row {$i}\n".$meta.str_repeat('x', 100)."\n";
    }
    file_put_contents($new, $large);
    clearstatcache();
    $cold = $get([]);
    verifyFilter(str_contains($cold, 'of 3002 entries') && str_contains($cold, 'row 3000'), 'Large log');
    verifyFilter($get([]) === $cold, 'Cached first page');
    verifyFilter(str_contains($get(['page' => 5]), 'row 2900'), 'Beyond cached offsets');
    file_put_contents($new, "[2026-12-18 18:34:00] local.ERROR\nMessage: latest entry\n", FILE_APPEND);
    clearstatcache();
    $updated = $get([]);
    verifyFilter(str_contains($updated, 'latest entry') && str_contains($updated, 'of 3003 entries'), 'Append invalidates cache');
    echo "Log filter checks passed.\n";
} finally {
    unlink($old);
    unlink($new);
    rmdir($root.'/logs');
    rmdir($root);
}
