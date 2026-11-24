<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        /** @var User $user */
        $user = $request->user('web');

        // Permissions are exactly what User::hasPermission() checks: the grants of the user's roles. school_admin has no
        // implicit access, it simply holds every permission, so its list is the full catalog.
        $permissions = DB::table('public.permissions')->join('public.permission_role', 'permission_role.permission_id', '=', 'permissions.id')
            ->join('public.role_user', 'role_user.role_id', '=', 'permission_role.role_id')->where('role_user.user_id', $user->getKey())
            ->distinct()->orderBy('permissions.name')->pluck('permissions.name')->all();
        $link = fn (string $table): ?int => ($id = DB::table('public.'.$table)->where('user_id', $user->getKey())->when(
            in_array($table, ['teachers', 'guardians', 'students'], true), fn ($query) => $query->whereNull('deleted_at'),
        )->value('id')) === null ? null : (int) $id;

        return response()->json(
            ['data' => [
                ...$user->only(['id', 'name', 'email']),
                'roles' => $user->roles()->orderBy('roles.name')->pluck('roles.name')->all(),
                'permissions' => $permissions,
                'teacher_id' => $link('teachers'),
                'guardian_id' => $link('guardians'),
                'student_id' => $link('students'),
                'staff_id' => $link('staff_members'),
            ]],
            headers: ['Cache-Control' => 'no-store, private'],
        );
    }
}
