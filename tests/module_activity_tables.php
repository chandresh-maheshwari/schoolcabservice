<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.default' => 'activity_test', 'database.connections.activity_test' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
], 'logging.default' => 'null']);

$files = glob(dirname(__DIR__).'/database/migrations/2026_12_21_*_create_*_logs_table.php');
if (count($files) !== 52) {
    throw new RuntimeException('Expected 52 independent log migrations');
}
Schema::create('drivers', fn ($table) => $table->id());
DB::table('drivers')->insert(['id' => 25]);
$migrations = [];
foreach ($files as $file) {
    $table = explode('_create_', basename($file, '_table.php'), 2)[1];
    $key = substr($table, 0, -5).'_id';
    $migration = require $file;
    $migration->up();
    $migrations[$table] = $migration;
    $columns = ['id', $key, 'action', 'message', 'performed_by', 'performed_by_type',
        'old_values', 'new_values', 'source', 'created_at', 'updated_at'];
    if (Schema::getColumnListing($table) !== $columns || !Schema::hasIndex($table, ['id'], 'primary')) {
        throw new RuntimeException("Invalid columns in {$table}");
    }
    $id = $table === 'role_permission_logs' ? '{"role_id":25,"permission_id":3}' : 25;
    foreach (['created', 'updated'] as $action) {
        DB::table($table)->insert([
            $key => $id, 'action' => $action, 'message' => "{$table} {$action}",
            'performed_by_type' => 'System', 'source' => 'system',
            'new_values' => '{"status":"active"}', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    if (DB::table($table)->where($key, $id)->orderBy('id')->pluck('id')->all() !== [1, 2]) {
        throw new RuntimeException("History not preserved in {$table}");
    }
}
DB::table('drivers')->where('id', 25)->delete();
if (DB::table('driver_logs')->count() !== 2) {
    throw new RuntimeException('Source deletion removed activity history');
}
foreach (array_reverse($migrations) as $table => $migration) {
    $migration->down();
    if (Schema::hasTable($table) || !Schema::hasTable('drivers')) {
        throw new RuntimeException("Rollback failed for {$table}");
    }
}
echo count($migrations)." independent migrations passed creation, insert and rollback checks.\n";
