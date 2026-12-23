<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Models\User;
use App\Observers\UserObserver;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Helpers\SchoolBranding;
use App\Models\School;
use App\Support\DateFormat;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        User::observe(UserObserver::class);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Log\Events\MessageLogged::class,
            [\App\Logging\RequestFailures::class, 'recorded']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Foundation\Http\Events\RequestHandled::class,
            [\App\Logging\RequestFailures::class, 'inspect']);
        foreach (DB::getConnections() as $connection) {
            \App\Support\ActivityContext::attach($connection);
        }
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Database\Events\ConnectionEstablished::class,
            static fn ($event) => \App\Support\ActivityContext::attach($event->connection)
        );
        \Illuminate\Support\Facades\Event::listen(
            [\Illuminate\Auth\Events\Login::class, \Illuminate\Auth\Events\Logout::class],
            [\App\Observers\ModuleActivity::class, 'authentication']
        );
        \Illuminate\Support\Facades\Event::listen(['eloquent.creating: *', 'eloquent.updating: *', 'eloquent.deleting: *'],
            static function ($event, $payload) {
                \App\Observers\ModuleActivity::beginWrite($payload[0]);
            });
        foreach (['created', 'updated', 'deleted'] as $action) {
            \Illuminate\Support\Facades\Event::listen("eloquent.{$action}: *", \App\Observers\ModuleActivity::class);
        }

        Blade::directive('displayDate', function ($expression) {
            return "<?php echo \\App\\Support\\DateFormat::formatDate({$expression}); ?>";
        });

        Blade::directive('displayDateTime', function ($expression) {
            return "<?php echo \\App\\Support\\DateFormat::formatDateTime({$expression}); ?>";
        });

        View::composer('*', function ($view) {
            $view->with('schoolBranding', SchoolBranding::current());
            $view->with('appDateFormat', DateFormat::DISPLAY_DATE);
            $view->with('appDateTimeFormat', DateFormat::DISPLAY_DATETIME);

            $schoolSlug = null;
            $authPermissions = [];
            $authIsSuperAdmin = false;
            $authCanAccessAllAdminRoutes = false;
            $cachePermissions = false;
            try {
                $user = Auth::user();
                // Layouts and partials share permissions only within this request.
                $attributes = request()->attributes;
                $key = '_view_permissions_'.($user?->id ?? 'guest').'_'.$user?->role_id;
                if ($attributes->has($key)) {
                    $view->with($attributes->get($key));
                    return;
                }
                if ($user && method_exists($user, 'isAdmin') && $user->isAdmin()) {
                    $authCanAccessAllAdminRoutes = true;
                }

                if ($user && method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
                    $authIsSuperAdmin = true;
                }

                if ($user && isset($user->role_id) && is_numeric($user->role_id)) {
                    $roleId = (int) $user->role_id;
                    $authPermissions = DB::table('role_permission')
                        ->join('permissions', 'permissions.id', '=', 'role_permission.permission_id')
                        ->where('role_permission.role_id', $roleId)
                        ->where('permissions.deleted', 0)
                        ->pluck('permissions.name')
                        ->map(fn ($name) => (string) $name)
                        ->values()
                        ->all();
                }

                if ($user && method_exists($user, 'isSchool') && $user->isSchool()) {
                    $authPermissions = array_values(array_unique(array_merge(
                        $authPermissions,
                        $user->schoolDefaultRoutePermissions()
                    )));
                    $schoolSlug = School::where('deleted', 0)
                        ->where('user_id', $user->id)
                        ->value('slug');
                }
                $cachePermissions = true;
            } catch (\Throwable $e) {
                report($e);
                $schoolSlug = null;
            }

            // Ensure critical management pages remain visible for Super Admins even if permissions are missing.
            if ($authIsSuperAdmin) {
                $authPermissions = array_values(array_unique(array_merge($authPermissions, [
                    'roles.index',
                    'roles.create',
                    'roles.store',
                    'roles.edit',
                    'roles.update',
                    'roles.destroy',
                    'permissions.index',
                    'permissions.create',
                    'permissions.store',
                    'permissions.edit',
                    'permissions.update',
                    'permissions.destroy',
                ])));
            }

            $permissions = [
                'currentSchoolSlug' => $schoolSlug,
                'authPermissionNames' => $authPermissions,
                'authIsSuperAdmin' => $authIsSuperAdmin,
                'authCanAccessAllAdminRoutes' => $authCanAccessAllAdminRoutes,
            ];
            if ($cachePermissions) {
                $attributes->set($key, $permissions);
            }
            $view->with($permissions);
        });

        // Auto-fill creator id for any model/table that has a user_id column.
        EloquentModel::creating(function ($model) {
            if (! empty($model->getAttribute('user_id'))) {
                return;
            }

            $currentUserId = Auth::id();

            if (! $currentUserId) {
                $sessionUserId = Session::get('userid');
                if (is_numeric($sessionUserId) && (int) $sessionUserId > 0) {
                    $currentUserId = (int) $sessionUserId;
                }
            }

            if (! $currentUserId) {
                try {
                    if (request()->bearerToken()) {
                        $jwtUser = JWTAuth::parseToken()->authenticate();
                        if ($jwtUser) {
                            Auth::setUser($jwtUser);
                            $currentUserId = $jwtUser->id;
                        }
                    }
                } catch (\Throwable $e) {
                    report($e);
                    $currentUserId = null;
                }
            }

            if (! $currentUserId) {
                $headerUserId = request()->header('X-Auth-User-Id');
                if (is_numeric($headerUserId) && (int) $headerUserId > 0) {
                    $currentUserId = (int) $headerUserId;
                }
            }

            if (! $currentUserId) {
                $inputUserId = request()->input('user_id');
                if (is_numeric($inputUserId) && (int) $inputUserId > 0) {
                    $currentUserId = (int) $inputUserId;
                }
            }

            if (! $currentUserId) {
                return;
            }

            static $tableHasUserId = [];
            $table = $model->getTable();

            if (! array_key_exists($table, $tableHasUserId)) {
                try {
                    $tableHasUserId[$table] = Schema::hasTable($table) && Schema::hasColumn($table, 'user_id');
                } catch (\Throwable $e) {
                    report($e);
                    $tableHasUserId[$table] = false;
                }
            }

            if (! $tableHasUserId[$table]) {
                return;
            }

            $model->setAttribute('user_id', $currentUserId);
        });
    }
}
