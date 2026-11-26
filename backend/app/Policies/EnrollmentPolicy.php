<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Enrollment changes are made by the administrator.
 */
final class EnrollmentPolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'enrollments.manage';
    }

    protected function writePermission(): string
    {
        return 'enrollments.manage';
    }
}
