<?php

use App\Http\Controllers\AdminHomeController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null, 'logging.default' => 'null', 'session.driver' => 'array']);
$user = new App\Models\User();
$user->id = 1;
$user->role_id = 5;
$user->setRelation('role', null);
Auth::setUser($user);

// Deliberately omit unrelated dashboard tables to catch unnecessary queries.
DB::statement('CREATE TABLE emergency_incidents (id INTEGER, status INTEGER, deleted INTEGER, created_at TEXT)');
DB::statement("INSERT INTO emergency_incidents VALUES (1,1,0,'2026-12-01'),(2,1,0,'2026-12-02'),(3,1,1,'2026-12-03')");
DB::statement('CREATE TABLE support_requests (status TEXT)');
DB::statement("INSERT INTO support_requests VALUES ('open'),('closed')");
DB::statement('CREATE TABLE leave_requests (status TEXT)');
DB::statement("INSERT INTO leave_requests VALUES ('requested'),('approved')");
DB::enableQueryLog();
$request = Request::create('/admin/dashboard/live-summary', 'GET', ['navbar' => 1]);
$data = (new AdminHomeController())->liveSummary($request)->getData(true)['data'];
if ($data['navbarAlertCounts'] !== ['sos' => 2, 'support' => 1, 'leave' => 1, 'total' => 4]
    || array_column($data['recentEmergencies'], 'id') !== [2]
    || count(DB::getQueryLog()) !== 4) {
    throw new RuntimeException('Unexpected navbar summary or query count');
}
echo "Navbar counts, latest incident and four-query limit passed.\n";
