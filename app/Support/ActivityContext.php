<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use WeakMap;

final class ActivityContext
{
    private static ?WeakMap $installed = null;

    // Opening a Child or Parent form materializes route points for the dropdown.
    // These writes are not manual Stop/Pickup actions.
    public static function syncPickupOptions(callable $sync): void
    {
        $attributes = request()->attributes;
        $previous = $attributes->get('_syncing_pickup_options');
        $attributes->set('_syncing_pickup_options', true);
        try {
            $sync();
        } finally {
            if ($previous === null) {
                $attributes->remove('_syncing_pickup_options');
            } else {
                $attributes->set('_syncing_pickup_options', $previous);
            }
        }
    }

    public static function syncingPickupOptions(): bool
    {
        return request()->attributes->get('_syncing_pickup_options') === true;
    }

    public static function startMobileSession(User $user, string $role, ?string $reference = null): ?string
    {
        if (!in_array($role, ['parent', 'driver'], true)) return null;
        try {
            $reference ??= bin2hex(random_bytes(32));
            $user->getConnection()->table('mobile_activity_sessions')->insert([
                'digest' => hash('sha256', $reference),
                'user_id' => $user->getKey(),
                'actor_type' => $role,
                'expires_at' => now('UTC')->addDays(90),
            ]);
            return $reference;
        } catch (\Throwable $error) {
            report($error);
            return null;
        }
    }

    public static function mobileActor(\Illuminate\Http\Request $request, ?Connection $connection = null): ?array
    {
        $reference = $request->header('X-Activity-Session');
        if (!is_string($reference) || !preg_match('/^[a-f0-9]{64}$/D', $reference)) return null;
        $connection ??= \Illuminate\Support\Facades\DB::connection();
        $lookup = $connection->getPdo()->prepare(
            'SELECT user_id,actor_type FROM mobile_activity_sessions WHERE digest=? AND expires_at>?'
        );
        $lookup->execute([hash('sha256', $reference), now('UTC')->toDateTimeString()]);
        return $lookup->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public static function panelSource($actor): string
    {
        $request = request();
        // Admin routes such as school.restore also use the school.* name.
        // Shared API endpoints instead identify the panel through the signed-in user.
        $school = $request->attributes->has('current_school')
            || $request->route('schoolSlug') !== null
            || ($actor instanceof User && $actor->isSchool() && !$actor->isAdmin());

        return $school ? 'School Panel' : 'Admin Panel';
    }

    public static function source(): string
    {
        $request = request();
        if (app()->runningInConsole() && !$request->route()) return 'System';
        if (!in_array('authweb.jwt', $request->route()?->middleware() ?? [], true)
            && $request->is('api/mobile/*', 'api/mobile-auth/*', 'api/subscriptions/*')) {
            return 'Mobile App';
        }
        return self::panelSource($request->user());
    }

    public static function attach(Connection $db): void
    {
        if ($db->getDriverName() !== 'mysql') {
            return;
        }
        $db->beforeExecuting(static function ($sql, $bindings, Connection $connection) {
            if ($connection->pretending() || !preg_match('/^\s*(insert|update|delete|replace|with)\b/i', $sql)) {
                return;
            }
            if (!self::installed($connection)) {
                return;
            }
            if (self::syncingPickupOptions() && preg_match('/^\s*(insert\s+into|update)\s+\x60?stops_pickup\x60?\s/i', $sql)) {
                $connection->getPdo()->exec('SET @scb_source=NULL, @scb_event=NULL, @scb_action=NULL');
                return;
            }
            $request = request();
            $source = self::source();
            $actor = $source === 'System' ? null : $request->user();
            $role = self::role($actor, $source);
            $actorId = $actor?->getAuthIdentifier();
            if ($source === 'Mobile App' && !$actorId) {
                if ($session = self::mobileActor($request, $connection)) {
                    $actorId = $session['user_id'];
                    $role = $session['actor_type'];
                }
            }
            $connection->getPdo()->prepare(
                'SET @scb_source=?, @scb_actor=?, @scb_role=?, @scb_action=NULL, @scb_child=NULL, @scb_event=NULL'
            )->execute([$source, $actorId, $role]);
        });
    }

    public static function installed(Connection $db): bool
    {
        if ($db->getDriverName() !== 'mysql') {
            return false;
        }
        self::$installed ??= new WeakMap;
        $pdo = $db->getPdo();
        return self::$installed[$pdo] ??= (bool) $pdo->query(
            "SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE()
             AND trigger_name='scb_history_vehicle_type_update' LIMIT 1"
        )->fetchColumn();
    }

    public static function role($actor, string $source): string
    {
        if (!$actor) {
            return $source === 'System' ? 'system' : 'guest';
        }
        if ($actor instanceof User) {
            foreach (['admin', 'school', 'driver', 'parent'] as $role) {
                if (match ($role) {
                    'admin' => $actor->isAdmin(),
                    'school' => $actor->isSchool(),
                    default => $actor->hasRole($role),
                }) {
                    return $role;
                }
            }
            return 'user';
        }
        return Str::snake(class_basename($actor));
    }
}
