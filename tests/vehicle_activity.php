<?php
require __DIR__.'/module_activity_menu.php';

use App\Models\Vehicle;
use App\Observers\ModuleActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$mapped = array_map([ModuleActivity::class, 'module'], (new ReflectionClass(ModuleActivity::class))->getConstant('TABLES'));
sort($mapped);
sort($tables);
checkActivity($mapped === $tables, json_encode(array_diff($mapped, $tables)));
Schema::create('vehicles', function ($table) {
    $table->id();
    $table->string('vehicle_number');
    $table->integer('status');
    $table->integer('deleted');
    $table->timestamps();
});
$route = app("router")->getRoutes()->getByName("activityLog.module");
$route->bind(Illuminate\Http\Request::create(route("activityLog.module", "vehicle")));
request()->setRouteResolver(fn () => $route);
request()->setUserResolver(fn () => $user);
$vehicle = Vehicle::create(['vehicle_number' => 'private-value']);
$observer = new ModuleActivity();
$observer->handle('eloquent.created: '.Vehicle::class, [$vehicle]);
$logs = DB::table('vehicle_logs')->where('vehicle_id', $vehicle->id);
$row = (clone $logs)->first();
checkActivity($row && $row->action === 'created' && $row->performed_by == 1 && $row->source === 'Admin Panel', 'Missing create or actor');
checkActivity(!str_contains($row->new_values, 'private-value'), 'Sensitive value copied');
checkActivity(str_contains($get('vehicle'), 'Vehicle created'), 'Vehicle UI');
$vehicle->update(['status' => 1]);
$observer->handle('eloquent.updated: '.Vehicle::class, [$vehicle]);
$vehicle->update(['deleted' => 1]);
checkActivity($logs->orderBy('id')->pluck('action')->all() === ['created','activated','deleted'], 'Update/delete');
DB::beginTransaction();
Vehicle::create(['vehicle_number' => 'rollback']);
DB::rollBack();
checkActivity(DB::table('vehicle_logs')->count() === 3, 'Rollback');
$vehicle->delete();
checkActivity((clone $logs)->where('action', 'deleted')->whereNotNull('new_values')->count() === 1, 'Soft delete missing');
checkActivity((clone $logs)->where('action', 'deleted')->whereNull('new_values')->count() === 1, 'Permanent delete missing');
$direct = Vehicle::create(['vehicle_number' => 'direct-delete', 'deleted' => 0]);
$direct->delete();
$observer->handle('eloquent.deleted: '.Vehicle::class, [$direct]);
checkActivity(DB::table('vehicle_logs')->where('vehicle_id', $direct->id)->where('action', 'deleted')->count() === 1, 'Direct deletion missing');
echo "Vehicle logging passed\n";

Schema::create('vehicle_types', function ($table) {
    $table->id();
    $table->string('vehicle_type');
    $table->integer('status');
    $table->integer('deleted');
    $table->integer('user_id');
    $table->integer('school_id')->nullable();
    $table->timestamps();
});
$controller = new class extends App\Http\Controllers\VehicleTypeController {
    protected function resolvePersistedUserId(Illuminate\Http\Request $request): ?int { return 1; }
    protected function resolveModuleOwnerUserId($request = null, $fallbackUserId = null, $candidateUserIds = []): ?int { return 1; }
    protected function resolveModuleSchoolId($request = null, $fallbackSchoolId = null, $candidateSchoolIds = [], $ownerUserId = null): ?int { return null; }
};
$input = Illuminate\Http\Request::create('/admin/vehicle-type', 'POST', ['vehicle_type' => 'Test Bus']);
checkActivity($controller->store($input)->getData()->success, 'Vehicle type create');
$typeLog = DB::table('vehicle_type_logs')->sole();
checkActivity($typeLog->vehicle_type_id == DB::table('vehicle_types')->value('id')
    && $typeLog->performed_by == 1 && $typeLog->action === 'created'
    && json_decode($typeLog->new_values)->vehicle_type === 'Test Bus', 'Vehicle type log');
checkActivity(str_contains($get('vehicle_type'), 'Vehicle Type created'), 'Vehicle type listing');
checkActivity(!$controller->store($input)->getData()->success && DB::table('vehicle_type_logs')->count() === 1, 'Duplicate type');
echo "Vehicle Type controller and listing passed\n";

$login = new Illuminate\Auth\Events\Login('web', $user, false);
event($login);
$observer->authentication($login);
event(new Illuminate\Auth\Events\Logout('web', $user));
checkActivity(DB::table('user_logs')->orderBy('id')->pluck('action')->all() === ['login','logout'], 'Session actions');

$type = App\Models\VehicleType::firstOrFail();
$type->update(['status' => 1]);
$type->update(['status' => 0]);
$type->update(['vehicle_type' => 'New Bus']);
$bulk = Illuminate\Http\Request::create('/', 'POST', ['ids' => [$type->id]]);
$bulk->setUserResolver(fn () => $user);
$controller->multiDelete($bulk);
$controller->multiDelete($bulk);
checkActivity(DB::table('vehicle_type_logs')->orderBy('id')->pluck('action')->all()
    === ['created','activated','deactivated','updated','deleted'], 'Vehicle Type status and bulk delete');
foreach ([
    [[], ['status'=>'approved'], ['approved']],
    [[], ['status'=>'rejected'], ['rejected']],
    [[], ['status'=>'cancelled'], ['cancelled']],
    [[], ['status'=>'expired'], ['expired']],
    [[], ['status'=>'pending'], ['status_changed']],
    [['expires_at'=>'2026-11-01'], ['expires_at'=>'2027-01-01'], ['renewed']],
    [[], ['driver_id'=>3, 'rc_image'=>'file'], ['assigned','document_uploaded']],
    [['driver_id'=>3], ['driver_id'=>4], ['reassigned']],
    [['driver_id'=>3], ['driver_id'=>null], ['unassigned']],
    [['rc_image'=>'file'], ['rc_image'=>null], ['document_removed']],
    [['rc_image'=>'file'], ['rc_image'=>'new'], ['document_replaced']],
    [[], ['password'=>'test'], ['password_changed']],
] as [$old, $new, $expected]) {
    checkActivity(App\Support\ActivityActions::changes('child_subscription', $old, $new) === $expected, implode(',', $expected));
}
echo "Session, status, document, subscription, assignment and bulk activity checks passed\n";

Schema::create('drivers', function ($table) { $table->id(); });
DB::table('drivers')->insert(['id' => 1]);
Schema::create('driver_vehicle_histories', function ($table) {
    $table->id();
    $table->integer('driver_id');
    $table->integer('vehicle_id');
    $table->integer('school_id');
    $table->integer('is_assigned');
    $table->integer('deleted');
    $table->timestamps();
});
foreach ([1,1,2,1] as $vehicleId) {
    App\Models\DriverVehicleHistory::recordAssignment(['driver_id'=>1,'vehicle_id'=>$vehicleId,'school_id'=>1]);
}
checkActivity(DB::table('driver_vehicle_history_logs')->orderBy('id')->pluck('action')->all()
    === ['assigned','unassigned','assigned','unassigned','assigned'], 'Driver reassignment logs');
echo "Driver history passed\n";

$schoolActor = new class extends App\Models\User {
    public function isSchool(): bool { return true; }
    public function isAdmin(): bool { return false; }
};
$schoolActor->id = 72;
$shared = app('router')->getRoutes()->getByName('api.vehicleType.store');
$shared->bind(Illuminate\Http\Request::create('/api/vehicle-type', 'POST'));
request()->setRouteResolver(fn () => $shared);
request()->setUserResolver(fn () => $schoolActor);
$schoolVehicle = Vehicle::create(['vehicle_number' => 'school-test', 'deleted' => 0, 'status' => 0]);
$schoolVehicle->update(['vehicle_number' => 'school-updated']);
$schoolVehicle->update(['status' => 1]);
$schoolVehicle->update(['deleted' => 1]);
$schoolVehicle->delete();
$schoolLogs = DB::table('vehicle_logs')->where('vehicle_id', $schoolVehicle->id)->get();
checkActivity($schoolLogs->count() === 5 && $schoolLogs->every(fn ($log) => $log->source === 'School Panel'), 'School API activity source');
checkActivity(str_contains($get('vehicle'), 'School Panel'), 'School source display');
event(new Illuminate\Auth\Events\Login('web', $schoolActor, false));
checkActivity(DB::table('user_logs')->where('user_id', 72)->value('source') === 'School Panel', 'School login source');
request()->setUserResolver(fn () => $user);
checkActivity(App\Support\ActivityContext::source() === 'Admin Panel', 'Admin API activity source');
echo "School and admin panel sources passed\n";
