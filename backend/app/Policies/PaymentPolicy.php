<?php

declare(strict_types=1);

namespace App\Policies;

/**
 * Receipts, allocations and refunds are handled by the finance manager only.
 */
final class PaymentPolicy extends PermissionPolicy
{
    protected function readPermission(): string
    {
        return 'finance.manage';
    }

    protected function writePermission(): string
    {
        return 'finance.manage';
    }
}
