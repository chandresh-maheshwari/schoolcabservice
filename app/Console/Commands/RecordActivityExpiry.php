<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecordActivityExpiry extends Command
{
    protected $signature = 'activity:record-expiry';
    protected $description = 'Record expired licences, registrations, insurance and subscription periods once';

    public function handle(): int
    {
        $now = now('Asia/Kolkata');
        DB::table('mobile_activity_sessions')->where('expires_at', '<=', now('UTC'))->delete();
        $count = 0;
        foreach ([
            ['drivers', 'driver', 'license_expiry_date', 'Driver licence'],
            ['vehicles', 'vehicle', 'rc_expiry_date', 'Vehicle RC'],
            ['vehicles', 'vehicle', 'insurance_expiry_date', 'Vehicle insurance'],
            ['child_subscriptions', 'child_subscription', 'expires_at', 'Child subscription'],
        ] as [$table, $module, $field, $label]) {
            $subscription = $table === 'child_subscriptions';
            $query = DB::table($table)->whereNotNull($field);
            if ($subscription) {
                // Sequelize stores UTC. Cash and sync flows store local wall time.
                $query->where('is_current', 1)->where('status', 'active')
                    ->whereRaw("expires_at <= CASE WHEN source='app' THEN ? ELSE ? END",
                        [$now->copy()->utc()->toDateTimeString(), $now->toDateTimeString()]);
            } else {
                $query->whereRaw('COALESCE(deleted,0)=0')->where($field, '>', '0000-00-00')
                    ->where($field, '<', $now->toDateString());
            }
            $logs = $module.'_logs';
            $key = $module.'_id';
            $action = $subscription ? 'expired' : 'document_expired';
            $query->whereNotExists(function ($sub) use ($logs, $key, $table, $field, $action) {
                $sub->selectRaw('1')->from($logs)->whereColumn($key, $table.'.id')
                    ->where('action', $action)
                    ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.{$field}')) = CAST({$table}.{$field} AS CHAR)");
            });
            foreach ((clone $query)->select('id')->lazyById(200) as $candidate) {
                $count += DB::transaction(function () use ($candidate, $query, $field, $action, $key, $label, $logs) {
                    $row = (clone $query)->where('id', $candidate->id)->lockForUpdate()->first();
                    if (!$row) {
                        return 0;
                    }
                    $date = $row->{$field};
                    $time = now();
                    DB::table($logs)->insert([
                        $key => $row->id, 'action' => $action, 'message' => $label.' expired',
                        'performed_by' => null, 'performed_by_type' => 'system', 'source' => 'System',
                        'old_values' => json_encode([$field => $date, 'expired' => false], JSON_THROW_ON_ERROR),
                        'new_values' => json_encode([$field => $date, 'expired' => true], JSON_THROW_ON_ERROR),
                        'created_at' => $time, 'updated_at' => $time,
                    ]);
                    return 1;
                });
            }
        }
        $this->info("Recorded {$count} expiry events.");
        return self::SUCCESS;
    }
}
