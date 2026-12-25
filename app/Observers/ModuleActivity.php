<?php

namespace App\Observers;

use App\Models\User;
use App\Support\ActivityActions;
use App\Support\ActivityContext;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class ModuleActivity
{
    private static ?\WeakMap $handled = null;

    // A fresh save or delete starts a new operation, even if the same model
    // instance is reused or a rolled-back transaction is retried.
    public static function beginWrite(Model $model): void
    {
        unset(self::$handled[$model]);
    }

    // Independent of the subset visible in the admin menu.
    public const TABLES = [
        'about_sections', 'benefit_section', 'bookings', 'children', 'child_subscriptions',
        'child_trip_pins', 'client_section', 'contact_messages', 'custom_route_locations',
        'device_tokens', 'driverdetails_legacy_20260320', 'drivers', 'driver_checklists',
        'driver_emergencies', 'driver_vehicle_histories', 'email_details', 'emergency_contacts',
        'emergency_incidents', 'emergency_types', 'faq_sections', 'hero_section', 'how_it_works',
        'leave_requests', 'login_otps', 'mobile_notifications', 'msb_app_section', 'otps',
        'package_details', 'parents', 'parent_profiles', 'permissions', 'personal_access_tokens',
        'pricing_plans', 'push_notification_settings', 'ratings', 'roles', 'role_permission',
        'routes', 'route_vehicle_replacements', 'schools', 'service', 'social_media', 'states',
        'stops_pickup', 'subscription_payments', 'support_requests', 'testimonial_sections',
        'trips', 'trip_vehicle_segments', 'users', 'vehicles', 'vehicle_types',
    ];

    public static function module(string $table): ?string
    {
        if (!in_array($table, self::TABLES, true)) {
            return null;
        }

        return $table === 'stops_pickup' ? 'stop_pickup' : Str::singular($table);
    }

    // Bulk updates bypass model events. Keep the original scoped update and lock
    // its matching rows until the history is written on the same connection.
    public static function bulkDelete(Builder $query, array $extra = []): void
    {
        $model = $query->getModel();
        if (ActivityContext::installed($model->getConnection())) {
            $query->update(['deleted' => 1] + $extra);
            return;
        }
        $model->getConnection()->transaction(function () use ($query, $extra, $model) {
            $rows = (clone $query)->lockForUpdate()->get([$model->getKeyName(), 'deleted']);
            if ($rows->isEmpty()) {
                return;
            }
            $query->whereKey($rows->modelKeys())->update(['deleted' => 1] + $extra);
            $observer = new self();
            foreach ($rows as $row) {
                if (!$row->deleted) {
                    $row->deleted = 1;
                    $row->syncChanges();
                    $observer->handle('eloquent.updated: '.get_class($row), [$row]);
                }
            }
        });
    }

    public function handle(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;
        if (!$model instanceof Model || !($module = self::module($model->getTable()))) {
            return;
        }

        try {
            if ($module === 'stop_pickup' && ActivityContext::syncingPickupOptions()) {
                return;
            }
            if (ActivityContext::installed($model->getConnection())) {
                return;
            }
            $action = Str::between($event, 'eloquent.', ':');
            self::$handled ??= new \WeakMap();
            if ((self::$handled[$model] ?? null) === $action) return;
            $values = $model->getAttributes();
            $key = $module === 'role_permission'
                ? json_encode(array_intersect_key($values, array_flip(['role_id', 'permission_id'])))
                : $model->getKey();
            $before = $action === 'created' ? null : $model->getRawOriginal();
            $after = $action === 'deleted' ? null : $values;
            if ($action === 'updated') {
                $changes = $model->getChanges();
                unset($changes['updated_at'], $changes['remember_token']);
                if (!$changes) {
                    return;
                }
                $before = array_intersect_key($before, $changes);
                $after = $changes;
            }

            $actions = $action === 'updated' ? ActivityActions::changes($module, $before, $after) : [$action];
            if ($action === 'created' && $module === 'driver_vehicle_history' && !empty($values['is_assigned'])) {
                $actions = ['assigned'];
            }
            $source = ActivityContext::source();
            $actor = $source === 'System' ? null : request()->user();
            if ($this->write($model, $module, $key, $actions, $before, $after, $source, $actor)) {
                self::$handled[$model] = $action;
            }
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public function authentication(Login|Logout $event): void
    {
        if ($event->user instanceof User) {
            self::$handled ??= new \WeakMap();
            if (isset(self::$handled[$event])) return;
            $this->session($event->user, $event instanceof Login ? 'login' : 'logout',
                $event->guard === 'web' ? ActivityContext::panelSource($event->user) : 'Mobile App');
            self::$handled[$event] = true;
        }
    }

    public function session(User $user, string $action, string $source): void
    {
        $this->write($user, 'user', $user->getKey(), [$action], null, null, $source, $user);
    }

    private function write(Model $model, string $module, mixed $key, array $actions, ?array $before,
        ?array $after, string $source, mixed $actor): bool
    {
        try {
            $type = ActivityContext::role($actor, $source);
            $actorId = $actor?->getAuthIdentifier();
            if ($source === 'Mobile App' && !$actorId
                && request()->hasHeader('X-Activity-Session')) {
                $session = ActivityContext::mobileActor(request(), $model->getConnection());
                $actorId = $session['user_id'] ?? null;
                $type = $session['actor_type'] ?? $type;
            }
            $now = now();
            $row = [
                $module.'_id' => $key,
                'performed_by' => $actorId,
                'performed_by_type' => $type,
                'old_values' => self::snapshot($before),
                'new_values' => self::snapshot($after),
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $rows = [];
            foreach (array_unique($actions) as $action) {
                $rows[] = $row + [
                    'action' => $action,
                    'message' => Str::headline($module).' '.str_replace('_', ' ', $action),
                ];
            }
            return $model->getConnection()->table($module.'_logs')->insert($rows);
        } catch (\Throwable $error) {
            report($error);
            return false;
        }
    }

    private static function snapshot(?array $values): ?string
    {
        if ($values === null) {
            return null;
        }

        // Never copy credentials, document contents or personal contact details.
        $safe = ['id', 'status', 'deleted', 'availability_status', 'seating_capacity',
            'vehicle_type', 'school_id', 'vehicle_id', 'driver_id', 'route_id', 'is_assigned'];
        foreach ($values as $field => $value) {
            if (!in_array($field, $safe, true)) {
                $values[$field] = '[redacted]';
            }
        }

        return json_encode($values, JSON_THROW_ON_ERROR);
    }
}
