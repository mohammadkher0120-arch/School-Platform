<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Other records still reference the one being removed.
 */
final class ResourceInUseException extends ApiException
{
    public const MESSAGE = 'The record is still in use and cannot be deleted.';

    public function errorCode(): string
    {
        return 'resource_in_use';
    }

    public function status(): int
    {
        return 409;
    }
}
