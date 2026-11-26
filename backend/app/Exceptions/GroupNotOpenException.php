<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The group is completed or cancelled.
 */
final class GroupNotOpenException extends ApiException
{
    public const MESSAGE = 'Students can only enroll in planned or active groups.';

    public function errorCode(): string
    {
        return 'group_not_open';
    }

    public function status(): int
    {
        return 409;
    }
}
