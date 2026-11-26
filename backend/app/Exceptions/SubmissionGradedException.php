<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A student tried to change a submission the teacher already graded.
 */
final class SubmissionGradedException extends ApiException
{
    public const MESSAGE = 'The submission has been graded and can no longer be changed.';

    public function errorCode(): string
    {
        return 'submission_graded';
    }

    public function status(): int
    {
        return 409;
    }
}
