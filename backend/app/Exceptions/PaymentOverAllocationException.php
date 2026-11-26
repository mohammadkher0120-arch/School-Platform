<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * More money was applied than the payment has left.
 */
final class PaymentOverAllocationException extends ApiException
{
    public const MESSAGE = 'The allocations exceed the unallocated amount of the payment.';

    public function errorCode(): string
    {
        return 'payment_over_allocation';
    }

    public function status(): int
    {
        return 409;
    }
}
