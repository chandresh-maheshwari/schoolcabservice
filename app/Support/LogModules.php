<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class LogModules
{
    // Only these activity tables can be queried through the admin menu.
    public const ACTIVITY = [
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

    public static function activityMessage(?string $message): string
    {
        // Older records can include the record label in the saved text.
        return preg_replace('/(?:\s*\((?:[^()\r\n]+?\s+)?ID\s*#\s*\d+\))+\s*$/i', '', $message ?? '');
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
