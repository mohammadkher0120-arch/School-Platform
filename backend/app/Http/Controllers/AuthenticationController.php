<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\TooManyLoginAttemptsException;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class AuthenticationController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();
        $key = 'auth:login:'.hash('sha256', Str::lower($credentials['email']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw new TooManyLoginAttemptsException(RateLimiter::availableIn($key));
        }

        // Match the stored address without regard to letter case, then authenticate with that exact value.
        $credentials['email'] = User::query()
            ->whereRaw('lower(email) = ?', [Str::lower($credentials['email'])])
            ->value('email') ?? $credentials['email'];

        // The web guard replaces the session ID and CSRF token on successful login.
        if (! Auth::guard('web')->attempt([...$credentials, 'is_active' => true])) {
            RateLimiter::hit($key, 60);

            throw new InvalidCredentialsException;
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

    /**
     * The signed-in account, its roles, its effective permissions and the profiles linked to it.
     */
    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user('web');

        return $this->respond([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles()->orderBy('roles.name')->pluck('roles.name')->all(),
            'permissions' => $user->permissionNames(),
            'teacher_id' => $user->teacher()->value('id'),
            'student_id' => $user->student()->value('id'),
        ]);
    }
}
