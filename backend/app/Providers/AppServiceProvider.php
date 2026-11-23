<?php

namespace App\Providers;

use App\Models\ClassSection;
use App\Models\User;
use App\Policies\ClassSectionPolicy;
use App\Services\TeachingScope;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TeachingScope::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(ClassSection::class, ClassSectionPolicy::class);

        Gate::define('has-permission', static function (Authenticatable $user, mixed $permission = null): bool {
            return $user instanceof User
                && is_string($permission)
                && $user->hasPermission($permission);
        });
    }
}
