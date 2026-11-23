<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use App\Services\UserAdministration;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    use RespondsWithJson;

    public function __construct(private readonly UserAdministration $administration) {}

    public function change(ChangePasswordRequest $request): Response|JsonResponse
    {
        $user = $request->user('web');
        $attributes = $request->validated();

        if (! Hash::check($attributes['current_password'], $user->password)) {
            return $this->message('The current password is incorrect.', 422);
        }

        $user->forceFill(['password' => $attributes['password']])->save();
        // Keep the session that made the change. Every other session of the account ends.
        $this->administration->revokeSessions($user, $request->session()->getId());

        return response()->noContent();
    }

    /**
     * Always answers the same way so the endpoint never reveals which addresses have accounts.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $this->storedEmail($request->validated('email'), activeOnly: true);
        if ($email !== null) {
            Password::sendResetLink(['email' => $email]);
        }

        return $this->message('If the address belongs to an active account, a reset link has been sent.', 202);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $email = $this->storedEmail($attributes['email'], activeOnly: true);

        $status = $email === null ? Password::INVALID_USER : Password::reset(
            ['email' => $email, 'token' => $attributes['token'], 'password' => $attributes['password']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $this->administration->revokeSessions($user);
            },
        );

        return $status === Password::PASSWORD_RESET
            ? $this->message('The password has been reset.', 200)
            : $this->message('The reset token is invalid or has expired.', 422);
    }

    private function storedEmail(string $email, bool $activeOnly): ?string
    {
        $query = User::query()->whereRaw('lower(email) = ?', [Str::lower($email)]);
        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->value('email');
    }
}
