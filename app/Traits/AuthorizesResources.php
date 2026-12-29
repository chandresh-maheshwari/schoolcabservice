<?php

namespace App\Traits;

use App\Models\Child;
use App\Models\Driver;
use App\Models\Parents;
use App\Models\Route;
use App\Models\School;
use App\Models\User;

/** Scopes belong to the authenticated User. user_id is often the creator, not the login. */
trait AuthorizesResources
{
    public function panelSchools()
    {
        $schools = School::where('user_id', $this->id)->where('deleted', 0);
        if ($slug = request()->route('schoolSlug')) {
            $schools->where('slug', $slug);
        }
        return $schools->select('id');
    }

    public function accessibleParents()
    {
        $query = Parents::query();
        if ($this->isAdmin()) return $query;
        if ($this->isSchool()) {
            return $query->where(function ($q) {
                // A newly created parent can be linked before their first child exists.
                $links = Child::select('parent_id')->whereNotNull('parent_id')
                    ->where(fn ($c) => $c->whereNull('deleted')->orWhere('deleted', 0));
                $q->where(fn ($new) => $new->where('user_id', $this->id)->whereNotIn('id', clone $links))
                    ->orWhereIn('id', $links->whereIn('school_id', $this->panelSchools()));
            });
        }
        if ($this->hasRole('Driver')) return $query->whereRaw('1 = 0');
        return $query->where($this->hasRole('Parent') ? 'login_user_id' : 'user_id', $this->id);
    }

    public function accessibleDrivers()
    {
        $query = Driver::query();
        if ($this->isAdmin()) return $query;
        if ($this->isSchool()) {
            return $query->where(fn ($q) => $q->whereIn('school_id', $this->panelSchools())
                ->orWhere(fn ($legacy) => $legacy->whereNull('school_id')->where('user_id', $this->id)));
        }
        if ($this->hasRole('Parent')) return $query->whereRaw('1 = 0');
        return $query->where($this->hasRole('Driver') ? 'login_user_id' : 'user_id', $this->id);
    }

    public function restrictChildren($query, bool $write = false)
    {
        if ($this->isAdmin()) return $query;
        if ($this->isSchool()) return $query->whereIn('school_id', $this->panelSchools());
        if ($this->hasRole('Parent') || $this->hasRole('Driver')) {
            if ($write) return $query->whereRaw('1 = 0');
            $query->where(fn ($q) => $q->whereNull('deleted')->orWhere('deleted', 0));
            if ($this->hasRole('Parent')) {
                return $query->whereIn('parent_id', $this->accessibleParents()->where('deleted', 0)->select('id'));
            }
            return $query->whereIn('route_id', Route::select('id')->where('deleted', 0)
                ->whereColumn('routes.school_id', 'children.school_id')
                ->whereIn('driver_id', $this->accessibleDrivers()->where('deleted', 0)->select('id')));
        }
        return $query->where('user_id', $this->id);
    }

    public function restrictPanelUsers($query)
    {
        if ($this->isAdmin()) return $query;
        return $query->where(function ($q) {
            $q->where('id', $this->id);
            if ($this->isSchool()) {
                $q->orWhereIn('id', $this->accessibleParents()->where('deleted', 0)->select('login_user_id'))
                    ->orWhereIn('id', $this->accessibleDrivers()->where('deleted', 0)->select('login_user_id'));
            }
        });
    }

    public function canAccessUser(int $id): bool
    {
        return $this->isAdmin() || $id === (int) $this->id
            || $this->restrictPanelUsers(User::query())->whereKey($id)->exists();
    }
}
