<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * The institute profile is changed by the administrator. Reading it needs no permission.
 */
final class InstituteProfilePolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'settings.manage';
    }

    protected function writePermission(): string
    {
        return 'settings.manage';
    }
}
