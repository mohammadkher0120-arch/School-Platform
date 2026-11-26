<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The login attempt did not match an active account.
 */
final class InvalidCredentialsException extends ApiException
{
    public const MESSAGE = 'Invalid email or password.';

    public function errorCode(): string
    {
        return 'invalid_credentials';
    }

    public function status(): int
    {
        return 401;
    }
}
