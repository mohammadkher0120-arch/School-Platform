<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A student tried to hand in homework after its due date.
 */
final class SubmissionClosedException extends ApiException
{
    public const MESSAGE = 'The due date has passed and this homework does not accept late submissions.';

    public function errorCode(): string
    {
        return 'submission_closed';
    }

    public function status(): int
    {
        return 409;
    }
}
