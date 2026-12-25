<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class LogModules
{
    public const APP_ROLES = ['driver_app' => 'driver', 'parent_app' => 'parent'];
    private const SESSIONS = ['login', 'logout'];
    private const PICKUP = ['picked_up', 'dropped', 'pickup_cancelled', 'stop_completed'];
    private const STOP_CHANGES = ['pickup_changed', 'pickup_cleared'];
    private const CONTACT_CHANGES = ['contact_added', 'contact_updated', 'contact_removed'];
    private const REPLACEMENTS = ['replacement_assigned', 'handover', 'driver_changed'];

    // Each section lists its audit tables and optional action filters.
    public const APP_SECTIONS = [
        'driver_app' => [
            'notifications' => ['Notifications', ['mobile_notification' => [], 'device_token' => []]],
            'sessions' => ['Login / Logout', ['user' => ['only' => self::SESSIONS]]],
            'profile' => ['Driver Profile', ['driver' => [], 'user' => ['except' => self::SESSIONS]]],
            'checklist' => ['Pre-trip Checklist', ['driver_checklist' => []]],
            'trip' => ['Trip', ['trip' => ['except' => [...self::PICKUP, ...self::REPLACEMENTS]]]],
            'pickup_drop' => ['Pickup / Drop', [
                'trip' => ['only' => self::PICKUP], 'child' => ['only' => self::PICKUP],
            ]],
            'emergency' => ['Emergency Alert', ['driver_emergency' => [], 'emergency_incident' => []]],
            // A normal trip also creates segments. Only a handover confirms a replacement.
            'replacement' => ['Vehicle Replacement', ['trip' => ['only' => ['handover']]]],
            'other' => ['Other Activity', []],
        ],
        'parent_app' => [
            'sessions' => ['Login / Logout', ['user' => ['only' => self::SESSIONS]]],
            'profile' => ['Parent Profile', ['parent' => [], 'parent_profile' => ['except' => self::CONTACT_CHANGES], 'user' => ['except' => self::SESSIONS]]],
            'child' => ['Child Management', ['child' => ['except' => self::STOP_CHANGES]]],
            'pickup_stop' => ['Pickup Stop', [
                'child' => ['only' => self::STOP_CHANGES], 'stop_pickup' => [], 'custom_route_location' => [],
            ]],
            'leave' => ['Leave Request', ['leave_request' => []]],
            'subscription' => ['Subscription & Payment', [
                'child_subscription' => [], 'booking' => [], 'subscription_payment' => ['only' => ['paid']],
            ]],
            'feedback' => ['Feedback / Rating', ['rating' => []]],
            'support' => ['Support Request', ['support_request' => []]],
            'contacts' => ['Emergency Contacts', ['emergency_contact' => [], 'parent_profile' => ['only' => self::CONTACT_CHANGES]]],
            'pickup_pin' => ['Pickup PIN', ['child_trip_pin' => []]],
            'notifications' => ['Notifications', ['mobile_notification' => [], 'device_token' => []]],
            'emergency' => ['Emergency Alert', ['emergency_incident' => [], 'driver_emergency' => []]],
            'other' => ['Other Activity', []],
        ],
    ];

    public static function appSources(string $app, ?string $section): array
    {
        if ($section !== null && $section !== 'other') {
            return self::APP_SECTIONS[$app][$section][1];
        }
        $sources = array_fill_keys(array_map(
            [\App\Observers\ModuleActivity::class, 'module'], \App\Observers\ModuleActivity::TABLES
        ), []);
        if ($section === null) return $sources;

        // Other Activity contains only actions with no dedicated section.
        foreach (self::APP_SECTIONS[$app] as [, $tables]) {
            foreach ($tables as $table => $rules) {
                if (!isset($sources[$table])) continue;
                if (!$rules) {
                    unset($sources[$table]);
                    continue;
                }
                $remaining = $sources[$table]['only'] ?? $rules['except'] ?? null;
                $covered = array_merge($sources[$table]['except'] ?? [], $rules['only'] ?? []);
                if ($remaining === null) {
                    $sources[$table] = ['except' => $covered];
                } elseif ($left = array_diff($remaining, $covered)) {
                    $sources[$table] = ['only' => array_values($left)];
                } else {
                    unset($sources[$table]);
                }
            }
        }
        return $sources;
    }

    public static function menuLabel(string $module): string
    {
        return self::activityLabel($module).(isset(self::APP_ROLES[$module]) ? ' Activity Log' : ' Log');
    }

    public const ACTIVITY = [
        'Mobile apps' => ['driver_app', 'parent_app'],
        'School & transport' => [
            'vehicle_type', 'vehicle', 'driver', 'school', 'route', 'package_detail',
        ],
        'Safety & operations' => [
            'emergency_type', 'emergency_incident', 'rating', 'stop_pickup', 'driver_vehicle_history',
        ],
        'Children & payments' => [
            'child', 'parent', 'subscription_payment',
        ],
    ];

    // Only modules with their own permanent-delete action show physical deletes.
    public const PERMANENT_DELETE_MODULES = ['school'];

    public static function activitySource(string $source, ?string $actor): string
    {
        $label = Str::headline($source);
        $role = strtolower(trim((string) $actor));

        return match (true) {
            $label === 'Mobile App' && $role === 'driver' => 'Mobile Panel - Driver',
            $label === 'Mobile App' && $role === 'parent' => 'Mobile Panel - Parent',
            $label === 'Admin Panel' && $role === 'school' => 'School Panel',
            default => $label,
        };
    }

    public static function activityMessage(object $record): string
    {
        if (isset($record->plan_data)) {
            $summary = SubscriptionActivity::message($record);
            if ($summary !== null) return $summary;
        }
        $name = Str::headline($record->record_module);
        $label = self::activityLabel($record->record_module);
        $subject = $name.($record->record_id !== null ? ' #'.$record->record_id : '');
        $message = preg_replace('/(?:\s*\((?:[^()\r\n]+?\s+)?ID\s*#\s*\d+\))+\s*$/i', '', $record->message ?? '');
        $prefix = '/^(?:'.preg_quote($name, '/').'|'.preg_quote($label, '/').')(?:\s+#\d+)?(?=\s|$)\s*/i';
        $detail = match ($record->action) {
            'soft_delete' => 'soft deleted',
            'permanent_delete' => 'permanently deleted',
            default => preg_replace($prefix, '', trim($message)),
        };
        if ($detail === '') {
            $detail = str_replace('_', ' ', $record->action);
        }
        return $subject.' '.$detail.(preg_match('/[.!?]$/', $detail) ? '' : '.');
    }

    public static function activityLabel(string $module): string
    {
        return match ($module) {
            'emergency_incident' => 'Emergency',
            'rating' => 'Feedback/Rating',
            'stop_pickup' => 'Stop Or Pickup Point',
            'driver_vehicle_history' => 'Driver History',
            'subscription_payment' => 'Payment History',
            'child_trip_pin' => 'Pickup PIN',
            'user' => 'User Account',
            default => Str::headline($module),
        };
    }

    // Device events can refer to features without a corresponding Laravel model.
    public const MOBILE = [
        'app', 'auth', 'child', 'driver', 'parent', 'location', 'trip', 'tracking',
        'payment', 'notification', 'theme', 'subscription', 'route', 'emergency',
        'profile', 'mobile', 'server',
    ];

    public static function options(array $extra = []): Collection
    {
        $names = self::MOBILE;
        $backend = dirname(base_path()).'/backend';
        foreach ([
            [app_path('Models'), '.php'],
            [app_path('Http/Controllers'), 'Controller.php'],
            [$backend.'/models', '.js'],
            [$backend.'/controllers', '.controller.js'],
        ] as [$folder, $suffix]) {
            if (!is_dir($folder) || !is_readable($folder)) {
                continue;
            }
            foreach (File::allFiles($folder) as $file) {
                $filename = $file->getFilename();
                if (!str_ends_with($filename, $suffix) || $filename === $suffix ||
                    preg_match('~(^|/)(Concerns|Traits|Contracts)(/|$)~', str_replace('\\', '/', $file->getRelativePath()))) {
                    continue;
                }
                $names[] = substr($filename, 0, -strlen($suffix));
            }
        }

        return collect($names)->merge($extra)->filter()
            ->map(fn ($name) => Str::headline($name))
            ->unique(fn ($name) => Str::lower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();
    }
}
