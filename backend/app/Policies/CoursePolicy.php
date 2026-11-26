<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Courses: the catalog is readable by every role, and only course managers change it.
 */
final class CoursePolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'courses.view';
    }

    protected function writePermission(): string
    {
        return 'courses.manage';
    }
}
