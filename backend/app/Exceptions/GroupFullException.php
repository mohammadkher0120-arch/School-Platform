<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * No seat is left in the group.
 */
final class GroupFullException extends ApiException
{
    public const MESSAGE = 'The group has reached its capacity.';

    public function errorCode(): string
    {
        return 'group_full';
    }

    public function status(): int
    {
        return 409;
    }
}
