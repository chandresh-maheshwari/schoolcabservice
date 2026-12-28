<?php

use Carbon\Carbon;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tymon\JWTAuth\Exceptions\TokenBlacklistedException;
use Tymon\JWTAuth\Manager;
use Tymon\JWTAuth\Token;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$app->instance('env', 'testing');
config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
    'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array',
    'logging.default' => 'null', 'jwt.secret' => bin2hex(random_bytes(32)), 'jwt.ttl' => 60, 'jwt.refresh_ttl' => 20160]);
(require database_path('migrations/2026_12_28_000001_create_jwt_tokens_table.php'))->up();
DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, password TEXT, role_id INTEGER, deleted INTEGER, status INTEGER)');
DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY, name TEXT)');
DB::table('roles')->insert(['id' => 5, 'name' => 'Super Admin']);
DB::table('roles')->insert(['id' => 12, 'name' => 'School']);
DB::statement('CREATE TABLE schools (id INTEGER PRIMARY KEY, user_id INTEGER, deleted INTEGER, slug TEXT)');
DB::table('schools')->insert(['id' => 8, 'user_id' => 2, 'deleted' => 0, 'slug' => 'demo-school']);
DB::table('users')->insert(['id' => 2, 'email' => 'school@example.test', 'password' => bcrypt('test-password'),
    'role_id' => 12, 'deleted' => 0, 'status' => 1]);
DB::table('users')->insert(['id' => 1, 'email' => 'admin@example.test', 'password' => bcrypt('test-password'),
    'role_id' => 5, 'deleted' => 0, 'status' => 1]);
function verifyJwt($ok, $reason) {
    if (!$ok) throw new RuntimeException($reason);
}
$cookies = [];
$call = function ($name, $status, $token = null, $body = []) use ($app, &$cookies) {
    Auth::forgetGuards();
    $route = app('router')->getRoutes()->getByName($name);
    $params = match ($name) {
        'school.loginAs' => ['school' => 8],
        'school.slug.login' => ['schoolSlug' => 'demo-school'],
        default => [],
    };
    $request = Request::create(route($name, $params), $route->methods()[0], $body, $cookies);
    $request->headers->set('Accept', 'application/json');
    if ($token !== null) $request->headers->set('Authorization', 'Bearer '.$token);
    $response = $app->make(Kernel::class)->handle($request);
    foreach ($response->headers->getCookies() as $cookie) $cookies[$cookie->getName()] = $cookie->getValue();
    $data = json_decode($response->getContent(), true);
    verifyJwt($response->status() === $status, $name.' expected '.$status.' got '.$response->status().' '.($data['message'] ?? ''));
    return $data;
};
$login = fn () => $call('api.login', 200, null, ['login' => 'admin@example.test', 'password' => 'test-password', 'source' => 'admin']);
$start = Carbon::now()->startOfSecond();
Carbon::setTestNow($start);
$other = $login()['token'];
$otherCookies = $cookies;
$cookies = [];
session()->flush();
$prior = $login()['token'];
$result = $login();
$first = $result['token'];
verifyJwt($result['success'] === true && $result['token_type'] === 'bearer'
    && $result['user'] === ['id' => 1], 'Login response metadata');
$row = DB::table('jwt_tokens')->where('token_hash', hash('sha256', $first))->first();
$ist = $start->copy()->setTimezone('Asia/Kolkata');
verifyJwt($row->created_at === $ist->toDateTimeString() && $row->updated_at === $row->created_at
    && $row->expires_at === $ist->copy()->addHour()->toDateTimeString()
    && $row->refresh_expires_at === $ist->copy()->addDays(14)->toDateTimeString(), 'IST timestamps');
$has = fn ($jwt) => DB::table('jwt_tokens')->where('token_hash', hash('sha256', $jwt))->exists();
verifyJwt(DB::table('jwt_tokens')->count() === 2 && !$has($prior) && $has($first) && $has($other), 'Device registration');
$manager = app(Manager::class);
$payload = $manager->decode(new Token($first));
verifyJwt($result['expires_in'] === 3600 && $payload['exp'] - $payload['iat'] === 3600, 'Access TTL');
$call('api.user', 200, $first);
$call('api.user', 200);
$call('api.user', 401, 'invalid');
$call('api.refreshToken', 401);
$call('api.logout', 401);
Carbon::setTestNow($start->copy()->addMinutes(61));
verifyJwt($call('api.user', 401, $first)['code'] === 'token_expired', 'Expired access');
$call('api.user', 401);
$fresh = $call('api.refreshToken', 200, $first);
verifyJwt($fresh['success'] === true && $fresh['token_type'] === 'bearer'
    && $fresh['expires_in'] === 3600 && $fresh['token'] !== $first, 'Refresh response metadata');
verifyJwt(!$has($first) && $has($fresh['token']) && $has($other), 'Device rotation');
verifyJwt($fresh['expires_in'] === 3600 && $fresh['token'] !== $first, 'Rotation');
$call('api.refreshToken', 401, $first);
$call('api.user', 200, $fresh['token']);
$rotated = $call('api.refreshToken', 200, $fresh['token'])['token'];
$call('api.user', 401, $fresh['token']);
$call('api.logout', 200, $rotated);
verifyJwt(!$has($rotated) && $has($other), 'Independent logout');
$call('api.user', 401, $rotated);
foreach ([$fresh['token'], $rotated] as $revoked) {
    try {
        $manager->decode(new Token($revoked));
        throw new RuntimeException('Token still valid');
    } catch (TokenBlacklistedException $e) {}
}
$cookies = $otherCookies;
session()->flush();
$other = $call('api.refreshToken', 200, $other)['token'];
$call('api.user', 200, $other);
DB::table('jwt_tokens')->where('token_hash', hash('sha256', $other))->delete();
$call('api.user', 401, $other);
$call('api.refreshToken', 401, $other);
$admin = $login()['token'];
$call('school.loginAs', 200);
$call('api.user', 401, $admin);
$school = App\Support\PanelJwt::current(request());
verifyJwt($call('api.user', 200, $school)['id'] === 2, 'School impersonation');
$call('logout.user', 302);
$call('api.user', 401, $school);
verifyJwt($call('api.user', 200, App\Support\PanelJwt::current(request()))['id'] === 1, 'Return to admin');
$call('logout.user', 302);
$school = $call('school.slug.login', 200, null, ['login' => 'school@example.test', 'password' => 'test-password'])['token'];
$call('api.user', 200, $school);
$call('logout.user', 302);
try {
    $manager->decode(new Token($school));
    throw new RuntimeException('School logout did not invalidate token');
} catch (TokenBlacklistedException $e) {}
$second = $login()['token'];
Carbon::setTestNow($start->copy()->addDays(13));
$last = $call('api.refreshToken', 200, $second)['token'];
Carbon::setTestNow($start->copy()->addDays(15));
verifyJwt(App\Support\PanelJwt::pruneExpired() === 1 && !$has($last), 'Refresh expiry cleanup');
verifyJwt($call('api.refreshToken', 401, $last)['code'] === 'refresh_expired', 'Refresh deadline moved');
$call('api.user', 401);
echo "Panel JWT login, expiration, refresh deadline, school switching and logout passed\n";
