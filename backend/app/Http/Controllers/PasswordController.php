<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exceptions\ConflictException;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\ForgotPasswordRequest;
use App\Http\Requests\ResetPasswordRequest;
use App\Models\User;
use App\Services\Users\UserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PasswordController extends Controller
{
    public function __construct(private readonly UserAccountService $accounts) {}

    public function change(ChangePasswordRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user('web');
        $attributes = $request->validated();

        if (! Hash::check($attributes['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
        }

        $user->forceFill(['password' => $attributes['password']])->save();
        // Keep the session that made the change. Every other session of the account ends.
        $this->accounts->revokeSessions($user, $request->session()->getId());

        return response()->noContent();
    }

    /**
     * Always answers the same way so the endpoint never reveals which addresses have accounts.
     */
    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        $email = $this->activeEmail($request->validated('email'));
        if ($email !== null) {
            Password::sendResetLink(['email' => $email]);
        }

        return response()->json(['message' => 'If the address belongs to an active account, a reset link has been sent.'], 202);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $attributes = $request->validated();
        $email = $this->activeEmail($attributes['email']);

        $status = $email === null ? Password::INVALID_USER : Password::reset(
            ['email' => $email, 'token' => $attributes['token'], 'password' => $attributes['password']],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                $this->accounts->revokeSessions($user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw new ConflictException('The reset token is invalid or has expired.', 'reset_token_invalid');
        }

        return response()->json(['message' => 'The password has been reset.']);
    }

    private function activeEmail(string $email): ?string
    {
        return User::query()->whereRaw('lower(email) = ?', [Str::lower($email)])->where('is_active', true)->value('email');
    }
}
