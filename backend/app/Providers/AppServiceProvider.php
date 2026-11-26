<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // The linked teacher and student ids are resolved once per request.
        $this->app->scoped(AccessScope::class);
    }

    public function boot(): void
    {
        // Outside production, a relation read without eager loading is a bug to fix, not a query to tolerate.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Authenticated API traffic is limited per account, and anonymous traffic per address.
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(300)
            ->by((string) ($request->user('web')?->getAuthIdentifier() ?? $request->ip())));

        // Reset and change attempts are limited per address and per account, separately for each endpoint.
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->path().'|'.$request->ip()));
        RateLimiter::for('password-change', fn (Request $request): Limit => Limit::perMinute(6)->by((string) $request->user('web')?->getAuthIdentifier()));

        // Chat messages are limited per account so one client cannot flood a room.
        RateLimiter::for('chat', fn (Request $request): Limit => Limit::perMinute((int) config('institute.chat.messages_per_minute'))
            ->by('chat|'.$request->user('web')?->getAuthIdentifier()));

        // The reset link targets the front end, which later posts the token to /api/auth/reset-password.
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => rtrim((string) config('app.url'), '/')
            .'/reset-password?token='.$token.'&email='.urlencode($user->getEmailForPasswordReset()));
    }
}
