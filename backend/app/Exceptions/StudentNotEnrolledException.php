<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Attendance or a mark was sent for a student outside the group.
 */
final class StudentNotEnrolledException extends ApiException
{
    public const MESSAGE = 'The student is not actively enrolled in this group.';

    public function errorCode(): string
    {
        return 'student_not_enrolled';
    }

    public function status(): int
    {
        return 409;
    }
}
