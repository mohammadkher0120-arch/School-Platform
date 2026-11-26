<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The state of a student in a group. Only active enrollments change state.
 */
enum EnrollmentStatus: string
{
    case Active = 'active';
    case Withdrawn = 'withdrawn';
    case Completed = 'completed';
}
