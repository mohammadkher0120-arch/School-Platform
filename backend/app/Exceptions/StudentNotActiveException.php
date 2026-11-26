<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * The student is inactive or archived.
 */
final class StudentNotActiveException extends ApiException
{
    public const MESSAGE = 'Only active students can be enrolled.';

    public function errorCode(): string
    {
        return 'student_not_active';
    }

    public function status(): int
    {
        return 409;
    }
}
