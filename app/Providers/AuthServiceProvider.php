<?php

namespace App\Providers;

use App\Models\User;
use App\Support\PermissionName;
use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array<class-string, class-string>
     */
    protected $policies = [
        \App\Models\Child::class => \App\Policies\ChildPolicy::class,
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        Gate::before(function ($user, string $ability, array $arguments) {
            if (($arguments[0] ?? null) instanceof \App\Models\Child) {
                return null;
            }
            if (! $user instanceof User) {
                return null;
            }

            $normalized = PermissionName::normalize($ability);
            if ($normalized === null) {
                return null;
            }

            return $user->canAccessAdminRoute($normalized);
        });
    }
}
