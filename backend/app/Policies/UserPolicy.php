<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Login accounts and roles are managed by the administrator only.
 */
final class UserPolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'users.manage';
    }

    protected function writePermission(): string
    {
        return 'users.manage';
    }
}
