<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The enrollment status cannot move that way.
 */
final class EnrollmentTransitionException extends ApiException
{
    public const MESSAGE = 'Only an active enrollment can be withdrawn or completed.';

    public function errorCode(): string
    {
        return 'enrollment_transition_invalid';
    }

    public function status(): int
    {
        return 409;
    }
}
