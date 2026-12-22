<?php

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function checkLogging(bool $ok, string $description): void
{
    if (!$ok) {
        throw new RuntimeException($description);
    }
}

$dir = sys_get_temp_dir().'/scb-log-'.bin2hex(random_bytes(6));
mkdir($dir);
try {
    config(['logging.channels.daily.path' => $dir.'/laravel.log', 'app.debug' => false]);
    Log::forgetChannel('stack');
    Log::forgetChannel('daily');
    $handler = app(ExceptionHandler::class);
    checkLogging(config('logging.channels.daily.days') === 0, 'Automatic log deletion enabled');
    for ($day = 1; $day <= 16; $day++) {
        touch(sprintf('%s/laravel-2000-01-%02d.log', $dir, $day));
    }
    Log::info('daily smoke test');
    checkLogging(count(glob($dir.'/laravel-*.log')) === 17, 'Older daily logs were removed');
    $error = new RuntimeException('sensitive-test-marker');
    report($error);
    report($error);
    $file = $dir.'/laravel-'.date('Y-m-d').'.log';
    checkLogging(is_file($file), 'Daily log missing');
    $contents = file_get_contents($file);
    checkLogging(str_contains($contents, 'daily smoke test'), 'Missing info log');
    checkLogging(substr_count($contents, 'Exception Class: RuntimeException') === 1, 'Unexpected error count');
    checkLogging(str_contains($contents, 'Request URL: N/A'), 'Missing CLI fallback');
    $original = app('request');
    $request = Request::create('/admin/driver/update/25?token=sensitive-test-marker', 'PUT');
    $route = new Illuminate\Routing\Route('PUT', 'admin/driver/update/{id}', [
        'uses' => App\Http\Controllers\DriverController::class.'@update',
        'controller' => App\Http\Controllers\DriverController::class.'@update',
    ]);
    $route->bind($request);
    $request->setRouteResolver(fn () => $route);
    app()->instance('request', $request);
    $user = new App\Models\User();
    $user->id = 17;
    Illuminate\Support\Facades\Auth::setUser($user);
    (static function () {
        report(new PDOException('sensitive-test-marker'));
    })();
    Illuminate\Support\Facades\Auth::forgetGuards();
    app()->instance('request', $original);
    $contents = file_get_contents($file);
    foreach (['Message: Driver update failed', 'Controller: DriverController', 'Method: update',
        'File: daily_logging.php', 'Line: ', 'User ID: 17', 'Request URL: /admin/driver/update/25',
        'Exception: Database operation failed', 'Stack Trace:'.PHP_EOL.'  #0 '] as $field) {
        checkLogging(str_contains($contents, PHP_EOL.$field), 'Missing field '.$field);
    }
    checkLogging(!str_contains($contents, 'sensitive-test-marker'), 'Sensitive error logged');
    config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
    $db = Illuminate\Support\Facades\DB::connection();
    $db->beginTransaction();
    $controller = new class extends App\Http\Controllers\Controller {
        public function exercise($db, $failure)
        {
            $db->beginTransaction();
            if ($failure) {
                throw $failure;
            }
            return 'early response';
        }
    };
    checkLogging($controller->callAction('exercise', [$db, null]) === 'early response', 'Response changed');
    checkLogging($db->transactionLevel() === 1, 'Early return leaked a transaction');
    $failure = new LogicException('sensitive-test-marker');
    try {
        $controller->callAction('exercise', [$db, $failure]);
        throw new RuntimeException('Controller exception swallowed');
    } catch (LogicException $caught) {
        checkLogging($caught === $failure, 'Controller exception changed');
        $handler->report($caught);
    }
    checkLogging($db->transactionLevel() === 1, 'Outer transaction not preserved');
    $db->rollBack();
    checkLogging(substr_count(file_get_contents($file), 'Exception Class: LogicException') === 1, 'Controller error count');
    foreach (['application/json', 'text/html'] as $accept) {
        $request = Request::create('/test', 'GET', [], [], [], ['HTTP_ACCEPT' => $accept]);
        $response = $handler->render($request, $error);
        checkLogging($response->getStatusCode() === 500 && !str_contains($response->getContent(), 'sensitive-test-marker'), 'Unsafe error response');
    }
    $request = Request::create('/test', 'POST', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $validation = ValidationException::withMessages(['name' => 'Name required']);
    $response = $handler->render($request, $validation);
    checkLogging($response->getStatusCode() === 422 && str_contains($response->getContent(), 'Name required'), 'Validation changed');
    $mobile = new App\Http\Controllers\MobileErrorController();
    $request = Request::create('/api/mobile/errors', 'POST', [
        'module' => 'trip', 'kind' => 'timeout', 'line' => 17, 'password' => 'sensitive-test-marker',
    ]);
    checkLogging($mobile->store($request)->getStatusCode() === 204, 'Mobile log rejected');
    config(['services.mobile_error_key' => 'test-key']);
    $request->headers->set('X-Mobile-Error-Key', 'test-key');
    $request->merge(['operation' => 'trip.startTrip', 'exception' => 'TimeoutError']);
    checkLogging($mobile->store($request)->getStatusCode() === 204, 'Node log rejected');
    $reader = new App\Http\Controllers\ActivityLogController();
    [$entries] = (new ReflectionMethod($reader, 'readPage'))->invoke($reader, $file, 0, 25);
    checkLogging(str_contains($entries[0]['message'], 'Node.js API') &&
        str_contains($entries[1]['message'], 'Flutter device report'), 'Missing mobile reports in admin reader');
    checkLogging($entries[0]['side'] === 'Mobile App' && $entries[1]['side'] === 'Mobile App', 'Mobile badge missing');
    checkLogging(in_array('Admin Panel', array_column($entries, 'side'), true), 'Admin badge missing');
    checkLogging(in_array(null, array_column($entries, 'side'), true), 'Unidentified source incorrectly labeled');
    $html = view('admin_layout.log-entries', [
        'entries' => $entries, 'page' => 1, 'perPage' => 25, 'pageSizes' => [10, 25, 50, 100],
        'total' => count($entries), 'filters' => [], 'unavailable' => false,
    ])->render();
    checkLogging(str_contains($html, '>Mobile App<') && str_contains($html, '>Admin Panel<'), 'Missing source badges');
    checkLogging(substr_count($html, 'badge rounded-pill') === count(array_filter(array_column($entries, 'side'))), 'Unexpected source badge');
    checkLogging(preg_match('~<td class="logs-source">\s*-\s*</td>~', $html) === 1, 'Missing dash for unidentified source');
    checkLogging(!str_contains(file_get_contents($file), 'sensitive-test-marker'), 'Sensitive mobile data logged');
    echo "Daily log and error response checks passed.\n";
} finally {
    Log::channel()->getLogger()->close();
    foreach (glob($dir.'/*.log') as $path) {
        unlink($path);
    }
    rmdir($dir);
}
