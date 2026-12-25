<?php

namespace App\Support;

use Illuminate\Support\Str;

final class ActivityActions
{
    public static function changes(string $module, array $old, array $new): array
    {
        if (array_key_exists('deleted', $new)) {
            return [$new['deleted'] ? 'deleted' : 'restored'];
        }
        if ($module === 'child') {
            foreach (['today_pickup_name', 'today_pickup_date', 'pickup_name', 'stop_name'] as $field) {
                if (array_key_exists($field, $new) && $new[$field] !== ($old[$field] ?? null)) {
                    return [blank($new[$field]) ? 'pickup_cleared' : 'pickup_changed'];
                }
            }
        }

        $actions = [];
        foreach ($new as $field => $value) {
            $previous = $old[$field] ?? null;
            if ($field === 'status' || str_ends_with($field, '_status')) {
                $status = strtolower(trim((string) $value));
                $actions[] = match ($status) {
                    'active', 'enabled' => 'activated',
                    'inactive', 'disabled' => 'deactivated',
                    'approved', 'rejected', 'expired', 'renewed', 'completed', 'resolved',
                    'started', 'refunded', 'suspended', 'paid', 'verified' => $status,
                    'cancelled', 'canceled' => 'cancelled',
                    '1', '0' => $field === 'status' && in_array($module, [
                        'vehicle', 'vehicle_type', 'driver', 'route', 'school', 'child', 'parent',
                        'package_detail', 'user', 'emergency_type', 'stop_pickup', 'booking',
                    ], true) ? ($status === '1' ? 'activated' : 'deactivated') : 'status_changed',
                    default => 'status_changed',
                };
            } elseif ($field === 'is_assigned') {
                $actions[] = $value ? 'assigned' : 'unassigned';
            } elseif (in_array($field, ['vehicle_id', 'driver_id', 'route_id', 'school_id', 'role_id'], true)) {
                $actions[] = !$value ? 'unassigned' : ($previous ? 'reassigned' : 'assigned');
            } elseif (Str::endsWith($field, ['_image', '_file', '_document', '_iamge', '_photo']) ||
                in_array($field, ['image', 'file', 'document', 'photo'], true)) {
                $actions[] = !$value ? 'document_removed' : ($previous ? 'document_replaced' : 'document_uploaded');
            } elseif ($field === 'password') {
                $actions[] = 'password_changed';
            } elseif ($module === 'child_subscription' && $field === 'expires_at'
                && $previous && $value && strtotime($value) > strtotime($previous)
                && ($new['status'] ?? 'active') === 'active') {
                $actions[] = 'renewed';
            }
        }

        return array_values(array_unique($actions ?: ['updated']));
    }
}
