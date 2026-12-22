<?php

use App\Http\Controllers\ActivityLogController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$root = sys_get_temp_dir().'/scb-failures-'.bin2hex(random_bytes(6));
mkdir($root.'/logs', 0700, true);
$app->useStoragePath($root);
$app->instance('env', 'testing');
config(['logging.default' => 'daily', 'logging.channels.daily.path' => $root.'/logs/laravel.log',
    'session.driver' => 'array', 'cache.default' => 'array', 'database.default' => 'sqlite',
    'database.connections.sqlite.database' => ':memory:']);
Log::forgetChannel('daily');
$kernel = app(Illuminate\Contracts\Http\Kernel::class);
function expectFailureLog($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
try {
    Route::post('/admin/test-validation', fn (Request $r) => $r->validate(['email' => 'required']));
    Route::post('/admin/test-duplicate', fn () => response()->json(['success' => false, 'message' => 'Mobile already exists private-marker']));
    Route::post('/admin/test-custom', fn () => response()->json(['success' => false, 'message' => 'private-marker']));
    Route::post('/admin/test-redirect', fn () => redirect('/')->withErrors(['file' => 'Image dimensions invalid']))->middleware('web');
    Route::post('/admin/test-reported', function () {
        Log::error('Already reported');
        return response()->json(['success' => false], 500);
    });
    Route::post('/admin/test-ok', fn () => response()->json(['success' => true]));
    foreach (['validation', 'duplicate', 'custom', 'reported', 'ok', 'redirect'] as $case) {
        $request = Request::create('/admin/test-'.$case, 'POST', ['_token' => csrf_token()]);
        $request->headers->set('Accept', 'application/json');
        $response = $kernel->handle($request);
        expectFailureLog($response->getStatusCode() === match ($case) {
            'validation' => 422, 'reported' => 500, 'redirect' => 302, default => 200
        }, $case.' '.$response->getStatusCode());
    }
    $html = view('common.browser-failures')->render();
    preg_match('/data-page="([^"]+)"/', $html, $matches);
    $request = Request::create('/browser-failure', 'POST', [
        'kind' => 'JavaScript error', 'page' => $matches[1], '_token' => csrf_token(),
    ]);
    $response = $kernel->handle($request);
    expectFailureLog($response->getStatusCode() === 204, 'browser '.$response->getStatusCode());
    $log = file_get_contents(glob($root.'/logs/laravel-*.log')[0]);
    expectFailureLog(!str_contains($log, 'private-marker') && substr_count($log, 'Message: ') === 6, 'Privacy or duplicate check');
    $request = Request::create('/admin/activity-log/logs');
    $request->headers->set('X-Log-Entries', '1');
    $request->setUserResolver(fn () => new class { public function isAdmin(): bool { return true; } });
    $entries = (new ActivityLogController())->index($request)->getContent();
    foreach (['Required field missing', 'Duplicate value', 'Operation rejected', 'Already reported',
        'File size or dimensions', 'JavaScript error'] as $label) {
        expectFailureLog(str_contains($entries, $label), $label);
    }
    echo "Request failure checks passed\n";
} finally {
    Log::channel('daily')->getLogger()->close();
    foreach (glob($root.'/logs/*') as $file) unlink($file);
    rmdir($root.'/logs');
    rmdir($root);
}
