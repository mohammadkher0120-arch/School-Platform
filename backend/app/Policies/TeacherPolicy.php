<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Teacher profiles are managed by the administrator only.
 */
final class TeacherPolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'teachers.manage';
    }

    protected function writePermission(): string
    {
        return 'teachers.manage';
    }
}
