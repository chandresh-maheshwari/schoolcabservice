<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionActivity
{
    public static function combine(Builder $events): Builder
    {
        // Payment verification writes the paid payment first, then activates
        // the linked plan in the same transaction. Pair adjacent events only.
        $sqlite = $events->getConnection()->getDriverName() === 'sqlite';
        $link = $sqlite ? "json_extract(plan_data, '$.child_subscription_id')"
            : "JSON_UNQUOTE(JSON_EXTRACT(plan_data, '$.child_subscription_id'))";
        $time = $sqlite ? "CAST(strftime('%s', created_at) AS INTEGER)" : 'UNIX_TIMESTAMP(created_at)';
        $events->select('app_activity.*')->selectRaw("CASE
            WHEN record_module = 'subscription_payment' THEN CAST($link AS SIGNED)
            WHEN record_module = 'child_subscription' THEN record_id END AS plan_id,
            $time AS event_time");
        $window = "OVER (PARTITION BY plan_id, performed_by_type, performed_by, source
            ORDER BY created_at, CASE WHEN action = 'paid' THEN 0 ELSE 1 END, id)";
        $ranked = DB::query()->fromSub($events, 'plans')->select('plans.*')->selectRaw("
            LAG(action) $window AS previous_action, LAG(event_time) $window AS previous_time,
            LEAD(action) $window AS next_action, LEAD(event_time) $window AS next_time,
            LEAD(plan_data) $window AS next_data");
        $activation = "('active','activated','renewed')";
        $valid = 'plan_id > 0 AND performed_by IS NOT NULL';
        $paired = "$valid AND action = 'paid' AND next_action IN $activation AND next_time - event_time BETWEEN 0 AND 5";
        return DB::query()->fromSub($ranked, 'history')->select('history.*')
            ->selectRaw("CASE WHEN $paired THEN next_action END AS plan_action,
                CASE WHEN $paired THEN next_data END AS linked_plan")
            ->whereRaw("COALESCE(($valid AND action IN $activation AND previous_action = 'paid'
                AND event_time - previous_time BETWEEN 0 AND 5), 0) = 0");
    }

    public static function message(object $row): ?string
    {
        $data = json_decode($row->plan_data, true) ?: [];
        $payment = $row->record_module === 'subscription_payment';
        $plan = $payment ? (json_decode($row->linked_plan ?? '{}', true) ?: []) : $data;
        $amount = $data['amount'] ?? null;
        $prefix = '';
        if ($payment && is_numeric($amount)) {
            $currency = strtoupper($data['currency'] ?? 'INR');
            $prefix = ($currency === 'INR' ? '₹' : $currency.' ')
                .preg_replace('/\.00$/', '', number_format((float) $amount, 2)).' paid';
        }
        $action = $payment ? ($row->plan_action ?? null) : $row->action;
        $verb = match ($action) {
            'active', 'activated' => 'activated',
            'renewed', 'expired', 'cancelled' => $action,
            default => null,
        };
        if (!$verb) return $prefix ? "$prefix (Payment #{$row->record_id})." : null;
        $type = $plan['package_type'] ?? '';
        $label = $plan['package_name'] ?? match (strtolower($type)) {
            '1month', 'monthly' => 'Monthly plan',
            '1day', 'daily' => 'Daily plan',
            '1year', 'yearly' => 'Annual plan',
            '' => 'Subscription #'.$row->plan_id,
            default => Str::headline($type).' plan',
        };
        $child = isset($plan['child_id']) ? ' for Child #'.$plan['child_id'] : '';
        return ($prefix ? $prefix.' — ' : '').$label.' '.$verb.$child.'.';
    }
}
