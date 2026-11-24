<?php

namespace App\Providers;

use App\Models\ClassSection;
use App\Models\User;
use App\Notifications\Sms\LogSmsGateway;
use App\Notifications\Sms\SmsGateway;
use App\Policies\ClassSectionPolicy;
use App\Services\TeachingScope;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TeachingScope::class);
        $this->app->bind(SmsGateway::class, fn (): SmsGateway => match (config('school_notifications.sms_driver')) {
            'log' => new LogSmsGateway,
            default => throw new InvalidArgumentException('Unsupported SMS driver. Bind an SmsGateway implementation for it.'),
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(ClassSection::class, ClassSectionPolicy::class);

        // Authenticated API traffic is limited per account, and anonymous traffic per address.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(300)
            ->by($request->user('web')?->getAuthIdentifier() ?? $request->ip()));

        // Reset and change attempts are limited per address and per account, separately for each endpoint.
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->path().'|'.$request->ip()));
        RateLimiter::for('password-change', fn (Request $request): Limit => Limit::perMinute(6)->by((string) $request->user('web')?->getAuthIdentifier()));

        // The reset link targets the front end, which later posts the token to /api/auth/reset-password.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim((string) config('app.url'), '/')
            .'/reset-password?token='.$token.'&email='.urlencode($user->getEmailForPasswordReset()));

        Gate::define('has-permission', static function (Authenticatable $user, mixed $permission = null): bool {
            return $user instanceof User
                && is_string($permission)
                && $user->hasPermission($permission);
        });
    }
}
