<?php
use App\Observers\ModuleActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$name = $argv[1] ?? '';
if (!preg_match('/^scb_activity_test_[a-f0-9]{16}$/D', $name)) {
    throw new RuntimeException('Requires the isolated database from backend/test_mobile_activity.cjs');
}
config(['database.connections.mysql.database'=>$name,'database.connections.mysql.url'=>null,
    'database.default'=>'mysql','logging.default'=>'null','session.driver'=>'array']);
DB::purge('mysql');
if (DB::selectOne('SELECT DATABASE() AS db')->db !== $name) {
    throw new RuntimeException('Unexpected database');
}
function verifyLog($ok, $message) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
}
try {
    $migration = require __DIR__.'/../database/migrations/2026_12_21_000152_record_module_activity.php';
    $migration->up();
    // Simulate a migration interrupted after only some triggers were installed.
    DB::unprepared('DROP TRIGGER scb_history_driver_update');
    $migration->up();
    (require __DIR__.'/../database/migrations/2026_12_22_000001_skip_activity_on_deleted_record_cleanup.php')->up();
    (require __DIR__.'/../database/migrations/2026_12_22_000002_prevent_overlapping_activity_triggers.php')->up();
    (require __DIR__.'/../database/migrations/2026_12_22_000003_record_permanent_delete_after_soft_delete.php')->up();
    if (!Schema::hasTable('mobile_activity_sessions')) {
        (require __DIR__.'/../database/migrations/2026_12_21_000153_create_mobile_activity_sessions.php')->up();
    }
    $total = DB::selectOne("SELECT count(*) AS n FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name LIKE 'scb_history_%'")->n;
    $tables = array_filter(ModuleActivity::TABLES, fn ($table) => Schema::hasTable($table));
    verifyLog($total === count($tables) * 3, 'Three triggers per activity table');
    DB::statement("SET SESSION sql_mode=''");
    // Exercise overlapping legacy and current contexts on the same physical
    // connection. Raw PDO keeps the Laravel hook from resetting the test flags.
    DB::beginTransaction();
    $pdo = DB::connection()->getPdo();
    $pdo->exec("SET @scb_source='Admin Panel', @scb_event='test', @scb_role='admin'");
    $pdo->exec("INSERT INTO drivers (id, status, deleted) VALUES (100, 0, 0)");
    foreach (["driver_name='Changed'", "driver_name='Changed'", 'status=1', 'status=1', 'status=0', 'status=1', 'deleted=1'] as $set) {
        $pdo->exec("UPDATE drivers SET {$set} WHERE id=100");
    }
    $pdo->exec("DELETE FROM drivers WHERE id=100");
    verifyLog(DB::table('driver_logs')->where('driver_id', 100)->orderBy('id')->pluck('action')->all()
        === ['created','updated','activated','deactivated','activated','deleted','deleted'], 'one log per actual change');
    verifyLog(DB::table('driver_logs')->where('driver_id',100)->where('action','deleted')->whereNull('new_values')->count() === 1, 'one permanent deletion');
    DB::rollBack();
    DB::beginTransaction();
    $json = DB::select('SELECT TABLE_NAME AS t,CHECK_CLAUSE AS c FROM information_schema.check_constraints WHERE constraint_schema=DATABASE()');
    foreach ($tables as $table) {
        $module = ModuleActivity::module($table);
        $values = $table === 'role_permission' ? ['role_id'=>1,'permission_id'=>2] : ['id'=>100];
        foreach ($json as $constraint) {
            if ($constraint->t === $table && preg_match('/json_valid\(\x60(\w+)\x60\)/i', $constraint->c, $matches)) {
                $values[$matches[1]] = '[]';
            }
        }
        DB::table($table)->insert($values);
        verifyLog(DB::table($module.'_logs')->count() === 1, "missing insert {$table}");
        $columns = Schema::getColumnListing($table);
        $field = array_values(array_intersect([
            'user_id','driverUserId','child_id','role_id','route_id','vehicle_id','name',
            'title','userId','event_key','tokenable_id','child_subscription_id',
        ], $columns))[0] ?? null;
        verifyLog($field !== null, "no update fixture for {$table}");
        DB::table($table)->update([$field=>71]);
        verifyLog(DB::table($module.'_logs')->count() === 2, "missing update {$table}");
        DB::table($table)->update([$field=>71]);
        verifyLog(DB::table($module.'_logs')->count() === 2, "unchanged update {$table}");
        DB::table($table)->delete();
        verifyLog(DB::table($module.'_logs')->count() === 3, "missing delete {$table}");
    }
    DB::rollBack();
    DB::beginTransaction();
    DB::table('drivers')->insert(['id'=>3,'license_expiry_date'=>'2021-03-12']);
    DB::table('vehicles')->insert(['id'=>4,'rc_expiry_date'=>'2021-04-12','insurance_expiry_date'=>'2021-05-12']);
    DB::table('child_subscriptions')->insert(['id'=>5,'status'=>'active','is_current'=>1,'expires_at'=>'2021-04-01 00:00:00']);
    foreach ([1,2] as $run) {
        Illuminate\Support\Facades\Artisan::call('activity:record-expiry');
        verifyLog(DB::table('vehicle_logs')->where('action','document_expired')->count() === 2,'RC and insurance expiry');
        verifyLog(DB::table('driver_logs')->where('action','document_expired')->count() === 1,'licence expiry');
        verifyLog(DB::table('child_subscription_logs')->where('action','expired')->count() === 1,'subscription expiry');
    }
    DB::rollBack();
    DB::beginTransaction();
    $actor = new class extends App\Models\User {
        public function isAdmin(): bool { return true; }
    };
    $actor->id = 46;
    $route = app('router')->getRoutes()->getByName('api.vehicleType.store');
    $route->bind(request());
    request()->setRouteResolver(fn () => $route);
    request()->setUserResolver(fn () => $actor);
    $manual = App\Models\StopPickup::create(['pickup_name'=>'Manual', 'status'=>0]);
    App\Support\ActivityContext::syncPickupOptions(function () {
        for ($i = 1; $i <= 4; $i++) {
            $auto = App\Models\StopPickup::create(['pickup_name'=>"Route point $i", 'status'=>0]);
            $auto->update(['stop_name'=>'Route end']);
        }
    });
    $manual->update(['status'=>1]);
    $pickupLogs = DB::table('stop_pickup_logs')->orderBy('id')->get();
    verifyLog($pickupLogs->pluck('action')->all() === ['created', 'activated']
        && $pickupLogs->every(fn ($log) => $log->stop_pickup_id == $manual->id), 'Only manual pickup actions should be recorded');
    $type = App\Models\VehicleType::create(['vehicle_type'=>'Coach','user_id'=>46]);
    $type->update(['vehicle_type'=>'Bus']);
    DB::table('vehicle_types')->insert(['vehicle_type'=>'Mini','user_id'=>46]);
    DB::update('UPDATE vehicle_types SET status=1');
    DB::table('vehicle_types')->update(['deleted'=>1]);
    $logs = DB::table('vehicle_type_logs')->orderBy('id')->get();
    verifyLog($logs->pluck('action')->all() === ['created','updated','created','activated','activated','deleted','deleted'], 'bulk and model actions');
    verifyLog($logs->every(fn ($r) => $r->source==='Admin Panel' && $r->performed_by==46 && $r->performed_by_type==='admin'), 'admin identity');
    verifyLog(json_decode($logs[1]->old_values)->vehicle_type==='Coach' && json_decode($logs[1]->new_values)->vehicle_type==='Bus','snapshots');
    DB::rollBack();
    verifyLog(!DB::table('vehicle_type_logs')->exists(), 'rollback');
    DB::beginTransaction();
    $originalRequest = request();
    foreach (['driver' => ['emergency_incidents', 'driver_checklists'],
        'parent' => ['children', 'parents', 'parent_profiles', 'leave_requests', 'support_requests',
            'ratings', 'emergency_contacts', 'child_subscriptions', 'subscription_payments']] as $role => $entities) {
        $user = new App\Models\User();
        $user->id = $role === 'driver' ? 200 : 201;
        $request = Illuminate\Http\Request::create('/api/mobile/activity-test', 'POST');
        $request->setRouteResolver(fn () => new Illuminate\Routing\Route('POST', 'api/mobile/activity-test', fn () => null));
        app()->instance('request', $request);
        $reference = App\Support\ActivityContext::startMobileSession($user, $role);
        verifyLog(strlen((string) $reference) === 64, 'Mobile session missing');
        $request->headers->set('X-Activity-Session', $reference);
        foreach ($entities as $table) {
            $module = ModuleActivity::module($table);
            $values = ['id' => 808];
            foreach ($json as $constraint) {
                if ($constraint->t === $table && preg_match('/json_valid\(\x60(\w+)\x60\)/i', $constraint->c, $matches)) {
                    $values[$matches[1]] = '[]';
                }
            }
            DB::table($table)->insert($values);
            $rows = DB::table($module.'_logs')->where($module.'_id', 808)->get();
            verifyLog($rows->count() === 1 && $rows[0]->performed_by == $user->id
                && $rows[0]->performed_by_type === $role && $rows[0]->source === 'Mobile App', $module.' app identity');
            if ($table === 'emergency_incidents') verifyLog($rows[0]->action === 'reported', 'Emergency alert missing');
            if ($table === 'children') verifyLog($rows[0]->action === 'created', 'Child creation missing');
        }
    }
    DB::rollBack();
    app()->instance('request', $originalRequest);
    echo "All module triggers and Laravel history passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, substr($e->getMessage(),0,650).PHP_EOL.$e->getLine().PHP_EOL);
    exit(1);
}
