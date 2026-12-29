<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
// use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Tymon\JWTAuth\Contracts\JWTSubject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
// use App\Models\WriterProfile;
use App\Models\Role;
use MongoDB\Laravel\Eloquent\Model;

use Illuminate\Foundation\Auth\User as Authenticatable;
// use MongoDB\Laravel\Auth\User as Authenticatable;


class User extends Authenticatable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;
    use \App\Traits\AuthorizesResources;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
// protected $collection = 'users'; // Mongo
    protected $table = 'users'; // SQL
    protected $fillable = [
        'first_name',
        'last_name',
        'mobile',
        'email',
        'username',
        'photo',
        'password',
        'role_id',
        'dashboard_card_order',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'dashboard_card_order' => 'array',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
        //  return (string) $this->_id;
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

//     public function role()
// {
//     return $this->belongsTo(Role::class, 'role_id', '_id');
// }
    public static function getuserdata($searchValue, $columnName, $columnSortOrder, $draw, $row, $rowperpage)
    {
        $allowedColumns = ['id', 'photo', 'first_name', 'last_name', 'mobile', 'email', 'status'];
        $resolvedColumnName = in_array($columnName, $allowedColumns, true) ? $columnName : 'id';
        $resolvedSortOrder = in_array($columnSortOrder, ['asc', 'desc'], true) ? $columnSortOrder : 'desc';

        $sql = DB::table('users')
            ->select('id', 'first_name', 'last_name', 'mobile', 'email', 'photo', 'role_id', 'status')
            ->where('deleted', 0);
        request()->user()->restrictPanelUsers($sql);

        if (!empty($searchValue)) {
            $sql->where(function($query) use ($searchValue) {
                $query->where('first_name', 'like', '%' . $searchValue . '%')
                      ->orWhere('last_name', 'like', '%' . $searchValue . '%')
                      ->orWhere('mobile', 'like', '%' . $searchValue . '%')
                      ->orWhere('email', 'like', '%' . $searchValue . '%')
                      ->orWhere('status', 'like', '%' . $searchValue . '%');
            });
        }

        $sql->orderBy($resolvedColumnName, $resolvedSortOrder);

        $query = $sql->skip($row)->take($rowperpage)->get();

        return $query;
    }

    public static function getuserdataTotal($searchValue, $columnName, $columnSortOrder, $draw, $row, $rowperpage)
    {
        $sql = DB::table('users')
            ->select('id')
            ->where('deleted', 0);
        request()->user()->restrictPanelUsers($sql);

        if (!empty($searchValue)) {
            $sql->where(function($query) use ($searchValue) {
                $query->where('first_name', 'like', '%' . $searchValue . '%')
                      ->orWhere('last_name', 'like', '%' . $searchValue . '%')
                      ->orWhere('mobile', 'like', '%' . $searchValue . '%')
                      ->orWhere('email', 'like', '%' . $searchValue . '%')
                      ->orWhere('status', 'like', '%' . $searchValue . '%');
            });
        }

        $query = $sql->count();
        return $query;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    // public function writerProfile()
    // {
    //     return $this->hasOne(WriterProfile::class);
    // }

    public function follow($userIdToFollow)
    {
        $following = is_string($this->following) ? json_decode($this->following, true) : $this->following;
        $following = is_array($following) ? $following : [];

        if (!in_array($userIdToFollow, $following)) {
            $following[] = $userIdToFollow;
            $this->following = json_encode($following);
            $this->save();
        }

        $userToFollow = User::find($userIdToFollow);
        if ($userToFollow) {
            $userToFollow->addFollower($this->id);
        }
    }

    public function addFollower($followerId)
    {
        $followers = is_string($this->followers) ? json_decode($this->followers, true) : $this->followers;
        $followers = is_array($followers) ? $followers : [];

        if (!in_array($followerId, $followers)) {
            $followers[] = $followerId;
            $this->followers = json_encode($followers);
            $this->save();
        }
    }

    public function followers()
    {
        return $this->belongsToMany(User::class, 'followers', 'user_id', 'follower_id');
    }

    public function following()
    {
        return $this->belongsToMany(User::class, 'followers', 'follower_id', 'user_id');
    }

    public function getFollowersAttribute($value)
    {
        return json_decode($value, true) ?? [];
    }

    public function getFollowingAttribute($value)
    {
        return json_decode($value, true) ?? [];
    }

    public function followerDetails()
    {
        return $this->hasMany(User::class, 'id', 'followers');
    }

    public function followingDetails()
    {
        return $this->hasMany(User::class, 'id', 'following');
    }

    /**
     * Check if the user has a specific permission through their role
     *
     * @param string $permissionName
     * @return bool
     */
    public function hasPermission($permissionName)
    {
        if (!$this->role_id) {
            return false;
        }

        $role = Role::find($this->role_id);
        if (!$role) {
            return false;
        }

        return $role->permissions()->where('name', $permissionName)->exists();
    }

    /**
     * Alias for hasPermission method to maintain compatibility with middleware
     *
     * @param string $permissionName
     * @return bool
     */
    public function hasPermissionTo($permissionName)
    {
        return $this->hasPermission($permissionName);
    }

    public function hasRole(string $roleName): bool
    {
        $resolvedRoleName = $this->resolveRoleName();
        if ($resolvedRoleName !== null) {
            return strcasecmp($resolvedRoleName, $roleName) === 0;
        }

        $legacyRoleMap = [
            5 => 'Super Admin',
            12 => 'School',
            13 => 'Admin',
        ];

        $roleId = (int) ($this->role_id ?? 0);
        return isset($legacyRoleMap[$roleId])
            && strcasecmp($legacyRoleMap[$roleId], $roleName) === 0;
    }

    public function isAdmin(): bool
    {
        $roleId = (int) ($this->role_id ?? 0);
        return $this->hasRole('Admin')
            || $this->isSuperAdmin()
            || in_array($roleId, [5, 13], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole('Super Admin') || (int) ($this->role_id ?? 0) === 5;
    }

    public function isSchool(): bool
    {
        return $this->hasRole('School') || (int) ($this->role_id ?? 0) === 12;
    }

    public function canAccessAdminRoute(?string $routeName): bool
    {
        return $this->routeAllowed($routeName, null);
    }

    // Navigation checks dozens of links. Keep the permission snapshot local
    // to rendering this request. Middleware still checks the database directly.
    public function canShowAdminLink(?string $routeName): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        $attributes = request()->attributes;
        $key = '_menu_permissions_'.(int) $this->role_id;
        if (!$attributes->has($key)) {
            $role = $this->role_id ? Role::find($this->role_id) : null;
            $names = $role?->permissions()->pluck('permissions.name')->all() ?? [];
            $attributes->set($key, array_fill_keys($names, true));
        }
        return $this->routeAllowed($routeName, $attributes->get($key));
    }

    private function routeAllowed(?string $routeName, ?array $menuPermissions): bool
    {
        if (! $routeName) {
            return true;
        }

        $alwaysAllowedRoutes = [
            'logout.user',
            'admin.profile',
            'profile.edit',
            'profile.update',
            'admin_layout.index',
            'school.dashboard',
            'school.profile.edit',
            'school.profile.update',
            'pushNotifications.index',
            'pushNotifications.send',
            'pushNotifications.settings',
            'pushNotifications.destroy',
            'school.pushNotifications.index',
            'school.pushNotifications.send',
            'school.pushNotifications.settings',
            'school.pushNotifications.destroy',
        ];

        $originalRouteName = $routeName;
        if (in_array($originalRouteName, $alwaysAllowedRoutes, true)) {
            return true;
        }

        // School panel routes are named like `school.vehicle.index` but permissions are stored
        // against the base route names (e.g. `vehicle.index`).
        if (str_starts_with($routeName, 'school.')) {
            $parts = explode('.', $routeName);
            // Only strip the `school.` prefix for nested school-panel routes like:
            // - school.vehicle.index  -> vehicle.index
            // - school.school.index   -> school.index
            // Keep top-level routes like `school.index` intact.
            if (count($parts) >= 3) {
                $routeName = implode('.', array_slice($parts, 1));
            }
        }

        // Admin-level accounts are the back-office owners. Keep the full panel reachable
        // even when the seeded/default role has not been assigned every route permission.
        if ($this->isAdmin()) {
            return true;
        }

        if ($menuPermissions === null ? $this->hasPermissionTo($routeName) : isset($menuPermissions[$routeName])) {
            return true;
        }

        if (! $this->isSchool()) {
            return false;
        }

        return in_array($routeName, self::schoolDefaultRoutePermissions(), true);
    }

    public static function schoolDefaultRoutePermissions(): array
    {
        // Shared by backend authorization and the frontend action buttons.
        return [
            'school.index',
            'school.trash',
            'school.restore',
            'school.edit',
            'school.update',
            'school.getCities',
            'school.getPincode',
            'emergencyType.index',
            'emergencyType.create',
            'emergencyType.store',
            'emergencyType.edit',
            'emergencyType.update',
            'emergencyType.destroy',
        ];
    }

    public function unfollow($userIdToUnfollow)
    {
        $following = is_string($this->following) ? json_decode($this->following, true) : $this->following;
        $following = is_array($following) ? $following : [];

        if (in_array($userIdToUnfollow, $following)) {
            $following = array_diff($following, [$userIdToUnfollow]);
            $this->following = json_encode(array_values($following));
            $this->save();
        }

        $userToUnfollow = User::find($userIdToUnfollow);
        if ($userToUnfollow) {
            $userToUnfollow->removeFollower($this->id);
        }
    }

    public function removeFollower($followerId)
    {
        $followers = is_string($this->followers) ? json_decode($this->followers, true) : $this->followers;
        $followers = is_array($followers) ? $followers : [];

        if (in_array($followerId, $followers)) {
            $followers = array_diff($followers, [$followerId]);
            $this->followers = json_encode(array_values($followers));
            $this->save();
        }
    }

    /**
     * The roles that belong to the user.
     */
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    private function resolveRoleName(): ?string
    {
        $role = $this->relationLoaded('role') ? $this->getRelation('role') : $this->role;

        if ($role && isset($role->name)) {
            $roleName = trim((string) $role->name);
            return $roleName !== '' ? $roleName : null;
        }

        return null;
    }
}
