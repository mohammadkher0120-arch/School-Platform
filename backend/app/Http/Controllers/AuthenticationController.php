<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthenticationController extends Controller
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $key = 'auth:login:'.hash('sha256', Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(
                ['message' => 'Too many login attempts.'],
                429,
                ['Retry-After' => (string) RateLimiter::availableIn($key)],
            );
        }

        // Match the stored address without regard to letter case, then authenticate with that exact value.
        $credentials['email'] = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower($credentials['email'])])
            ->value('email') ?? $credentials['email'];

        // The web guard replaces the session ID and CSRF token on successful login.
        if (! Auth::guard('web')->attempt([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'Invalid email or password.'], 401);
        }

        RateLimiter::clear($key);

        return $this->me($request);
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(
            ['data' => $request->user('web')->only(['id', 'name', 'email'])],
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
