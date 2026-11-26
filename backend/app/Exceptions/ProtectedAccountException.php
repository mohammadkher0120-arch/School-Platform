<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * An administrator tried to lock themselves out.
 */
final class ProtectedAccountException extends ApiException
{
    public const MESSAGE = 'You cannot disable your own account or remove your own administrator role.';

    public function errorCode(): string
    {
        return 'account_protected';
    }

    public function status(): int
    {
        return 409;
    }
}
