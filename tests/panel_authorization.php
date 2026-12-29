<?php

use App\Models\Child;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array',
    'logging.default' => 'null', 'app.debug' => true]);

function ensureAccess($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}

try {
    DB::unprepared("
        CREATE TABLE users (id INTEGER PRIMARY KEY, role_id INTEGER, deleted INTEGER DEFAULT 0, status INTEGER DEFAULT 1, password TEXT, email TEXT, first_name TEXT, updated_at TEXT);
        CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE permissions (id INTEGER PRIMARY KEY, name TEXT);
        CREATE TABLE role_permission (role_id INTEGER, permission_id INTEGER);
        CREATE TABLE parents (id INTEGER PRIMARY KEY, user_id INTEGER, login_user_id INTEGER, deleted INTEGER);
        CREATE TABLE schools (id INTEGER PRIMARY KEY, user_id INTEGER, status INTEGER, deleted INTEGER);
        CREATE TABLE drivers (id INTEGER PRIMARY KEY, user_id INTEGER, login_user_id INTEGER, school_id INTEGER, deleted INTEGER);
        CREATE TABLE routes (id INTEGER PRIMARY KEY, driver_id INTEGER, school_id INTEGER, deleted INTEGER);
        CREATE TABLE children (id INTEGER PRIMARY KEY, user_id INTEGER, parent_id INTEGER, school_id INTEGER, route_id INTEGER, deleted INTEGER, secret_pin TEXT);
        INSERT INTO roles VALUES (5,'Super Admin'),(16,'school'),(15,'Parent'),(14,'Driver');
        INSERT INTO users (id, role_id) VALUES (1,5),(2,16),(5,15),(10,15),(12,14);
        INSERT INTO parents VALUES (65,1,5,0),(66,2,10,0);
        INSERT INTO schools VALUES (8,2,1,0),(9,3,1,0);
        INSERT INTO drivers VALUES (40,1,12,8,0),(41,1,13,9,0);
        INSERT INTO routes VALUES (50,40,8,0),(51,41,9,0);
        INSERT INTO children VALUES (70,1,65,8,50,0,'private'),(71,1,66,9,51,0,'private'),(72,1,65,9,51,0,'private');
        INSERT INTO permissions VALUES (1,'users.edit'),(2,'users.update'),(3,'child.destroy'),(4,'child.update');
        INSERT INTO role_permission VALUES (16,1),(15,2),(16,3),(16,4);
        ALTER TABLE children ADD COLUMN status INTEGER DEFAULT 1;
        ALTER TABLE parents ADD COLUMN status INTEGER DEFAULT 1;
        CREATE TABLE vehicles (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER);
        CREATE TABLE bookings (id INTEGER PRIMARY KEY, user_id INTEGER, school_id INTEGER);
        CREATE TABLE mobile_activity_sessions (digest TEXT PRIMARY KEY, user_id INTEGER, actor_type TEXT, expires_at TEXT);
        UPDATE users SET email='parent@example.test' WHERE id=5;
        INSERT INTO vehicles VALUES (11,2,8),(12,2,9);
        INSERT INTO bookings VALUES (11,2,8),(12,2,9);
    ");
    $call = function ($actor, $verb, $path, $status, $body = []) use ($app) {
        Auth::setUser(User::findOrFail($actor));
        $request = Request::create('/api/'.$path, $verb, $body);
        $request->headers->set('Accept', 'application/json');
        $request->headers->set('X-Auth-User-Id', '1');
        $response = $app->make(Kernel::class)->handle($request);
        $data = json_decode($response->getContent(), true);
        ensureAccess($response->status() === $status, "$actor $verb $path expected $status got ".$response->status().' '.($data['message'] ?? ''));
        return $data;
    };
    $denied = $call(5, 'GET', 'users/10/edit', 403, ['user_id' => 1]);
    ensureAccess($denied['message'] === 'You do not have permission to access this user', 'User denial');
    ensureAccess($call(5, 'GET', 'users/5/edit', 200)['data']['id'] === 5, 'Own user');
    $call(1, 'GET', 'users/10/edit', 200);
    ensureAccess($call(1, 'GET', 'child/active-count', 200)['count'] === 3, 'Admin child access');
    ensureAccess($call(1, 'GET', 'parent/active-count', 200)['count'] === 2, 'Admin parent access');
    ensureAccess($call(2, 'GET', 'child/active-count', 200)['count'] === 1, 'School child access');
    ensureAccess($call(2, 'GET', 'parent/active-count', 200)['count'] === 1, 'School parent access');
    $call(2, 'GET', 'users/5/edit', 200);
    $call(2, 'GET', 'users/10/edit', 403);
    $call(5, 'PUT', 'users/10', 403);
    $call(5, 'PUT', 'users/5', 403, ['role_id' => 5]);
    $call(5, 'POST', 'register', 403, ['role_id' => 5]);
    $call(5, 'PUT', 'users/5', 200, ['first_name' => 'Parent A']);
    ensureAccess(User::find(5)->first_name === 'Parent A', 'Own update');
    $call(5, 'POST', 'profile/10', 403);
    $call(1, 'DELETE', 'users/1', 403);
    $call(1, 'POST', 'users/multi-delete', 403, ['ids' => [10, 1]]);
    $call(5, 'GET', 'child/71/edit', 403);
    $call(5, 'GET', 'child/70/edit', 200);
    $call(5, 'GET', 'child/72/edit', 200);
    $child = $call(12, 'GET', 'child/70/edit', 200)['child'];
    ensureAccess($child['id'] === 70 && !isset($child['secret_pin']), 'Driver child fields');
    $call(12, 'GET', 'child/71/edit', 403);
    $call(12, 'PUT', 'child/70', 403);
    $call(2, 'PUT', 'child/71', 403);
    $call(2, 'GET', 'subscriptions/current', 403, ['child_id' => 71]);
    $call(2, 'GET', 'parent/66/edit', 403);
    $call(2, 'DELETE', 'child/71/childImage', 403);
    $call(2, 'POST', 'child/70/set-parent', 403, ['parent_id' => 66]);
    $call(2, 'POST', 'child/multi-delete', 403, ['ids' => [70,71]]);
    $call(2, 'DELETE', 'parent/65', 403);
    $call(2, 'GET', 'driver/41/edit', 403);
    $call(2, 'GET', 'vehicle/12/edit', 403);
    $call(2, 'DELETE', 'vehicle/12', 403);
    $call(2, 'PUT', 'booking/12', 403);
    $call(2, 'POST', 'booking/multi-delete', 403, ['ids' => [11,12]]);
    $call(2, 'DELETE', 'routes/51', 403);
    $call(2, 'DELETE', 'school/9', 403);
    ensureAccess(User::find(2)->can('update', Child::find(70)), 'School child');
    ensureAccess(User::find(2)->restrictChildren(Child::query())->pluck('id')->all() === [70], 'School sibling isolation');
    ensureAccess(User::find(1)->can('view', Child::find(71)), 'Admin child');
    ensureAccess(User::find(1)->accessibleParents()->count() === 2, 'Admin parents');
    ensureAccess(DB::table('children')->sum('deleted') === 0 && User::find(5)->role_id === 15, 'No denied writes');
    $call(5, 'GET', 'mobile/children/71/trips', 401);
    $token = bin2hex(random_bytes(32));
    $reference = hash('sha256', $token);
    DB::table('mobile_activity_sessions')->insert(['digest' => hash('sha256', $reference),
        'user_id' => 5, 'actor_type' => 'parent', 'expires_at' => now('UTC')->addDay()]);
    $mobile = function ($credential, $id, $email = 'parent@example.test') use ($reference) {
        $req = Request::create('/api/mobile/children/'.$id.'/trips', 'GET', ['email' => $email]);
        $req->setRouteResolver(fn () => app('router')->getRoutes()->match($req));
        $req->headers->set('X-Activity-Session', $reference);
        if ($credential) $req->headers->set('Authorization', 'Bearer '.$credential);
        return (new App\Http\Middleware\AuthenticateMobileAccount)->handle($req,
            fn () => response()->json(['id' => Auth::id()]))->status();
    };
    ensureAccess($mobile(null, 70) === 401 && $mobile($reference, 70) === 401, 'Audit header is not authorization');
    ensureAccess($mobile($token, 70) === 200 && $mobile($token, 71) === 403, 'Mobile child scope');
    ensureAccess($mobile($token, 70, 'other@example.test') === 403, 'Mobile account scope');
    DB::table('mobile_activity_sessions')->update(['expires_at' => now('UTC')->subMinute()]);
    ensureAccess($mobile($token, 70) === 401, 'Expired mobile session');
    echo "Panel and mobile authorization checks passed\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage().PHP_EOL);
    exit(1);
}
