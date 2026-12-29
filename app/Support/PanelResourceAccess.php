<?php

namespace App\Support;

use App\Helpers\IdEncoder;
use App\Http\Controllers\{AdminHomeController, ChildController, DriverController, ParentController, UserAuthController, UserController};
use App\Http\Controllers\ChildSubscriptionController;
use App\Models\Child;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class PanelResourceAccess
{
    // Check record ownership separately from module permissions, including unnamed routes.
    public function deniedResource(Request $request): ?string
    {
        $actor = $request->user();
        $route = $request->route();
        $type = match ($route->getControllerClass()) {
            UserController::class, UserAuthController::class => 'user',
            AdminHomeController::class => 'profile',
            ChildController::class => 'child',
            ChildSubscriptionController::class => 'subscription',
            ParentController::class => 'parent',
            DriverController::class => 'driver',
            default => null,
        };
        if (!$type) return (new PanelModuleAccess)->deniedResource($request);
        $method = $route->getActionMethod();
        if ($type === 'subscription') {
            if ($actor->isAdmin() || !$request->filled('child_id')) return null;
            $childId = $request->input('child_id');
            if (!is_scalar($childId) || !ctype_digit((string) $childId) || $actor->hasRole('Driver')) return 'child';
            $query = $actor->restrictChildren(Child::query());
            return $query->whereKey($childId)->exists() ? null : 'child';
        }
        if ($type === 'profile' && !in_array($method, ['edit', 'update', 'updatePhoto'], true)) return null;

        $target = $request->route('id') ?? $request->route($type);
        if ($target instanceof Model) $target = $target->getKey();
        if ($method === 'showUser') {
            $target = IdEncoder::decode($request->route('encodedUserId')) ?? 0;
        }
        $bulk = in_array($method, ['multiDelete', 'permanentMultiDelete'], true);
        $ids = $bulk ? (array) $request->input('ids', []) : ($target === null ? [] : [$target]);
        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) return $type;
        }
        $ids = array_unique(array_map('intval', $ids));
        $deleting = $bulk || in_array($method, ['destroy', 'deleteUser', 'deleteUserAndData'], true);
        if ($type === 'user' && $deleting && in_array((int) $actor->id, $ids, true)) return 'user';
        if ($actor->isAdmin()) return null;

        if ($type === 'parent' && $method === 'store' && $request->filled('child_id')) {
            $childId = $request->input('child_id');
            if (!is_scalar($childId) || !ctype_digit((string) $childId)
                || !$actor->restrictChildren(Child::query(), true)->whereKey($childId)->exists()) return 'child';
        }
        if ($type === 'child' && $request->filled('parent_id')
            && in_array($method, ['store', 'update', 'setParent'], true)) {
            $parent = $request->input('parent_id');
            if (!is_scalar($parent) || !ctype_digit((string) $parent)
                || !$actor->accessibleParents()->where('deleted', 0)->whereKey($parent)->exists()) return 'parent';
        }
        if (!$ids) return null;
        $id = reset($ids);
        if ($type === 'profile') return $id === (int) $actor->id ? null : 'user';
        if ($type === 'user') {
            if ($bulk || $deleting || in_array($method, ['restore', 'toggleUserStatus'], true)) return 'user';
            if (!$request->isMethod('GET') && $id !== (int) $actor->id) return 'user';
            return $actor->canAccessUser($id) ? null : 'user';
        }
        if ($type === 'child') {
            if ($bulk) {
                $query = $actor->restrictChildren(Child::query(), true);
                return $query->whereKey($ids)->count() === count($ids) ? null : 'child';
            }
            $child = Child::find($id);
            $ability = $request->isMethodSafe() ? 'view' : ($deleting ? 'delete' : 'update');
            return $child && $actor->can($ability, $child) ? null : 'child';
        }
        $query = $type === 'parent' ? $actor->accessibleParents() : $actor->accessibleDrivers();
        if ($query->whereKey($ids)->count() !== count($ids)) return $type;
        // A parent deletion cascades to all siblings, including those in other schools.
        if ($type === 'parent' && $deleting) {
            $outside = Child::whereIn('parent_id', $ids)->whereNotIn('id',
                $actor->restrictChildren(Child::select('id'), true));
            if ($outside->exists()) return 'parent';
        }
        return null;
    }
}
