<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A refund larger than what was applied to the invoice, or left unallocated on the payment.
 */
final class RefundExceedsAvailableException extends ApiException
{
    public const MESSAGE = 'The refund exceeds the amount available on the payment.';

    public function errorCode(): string
    {
        return 'refund_exceeds_available';
    }

    public function status(): int
    {
        return 409;
    }
}
