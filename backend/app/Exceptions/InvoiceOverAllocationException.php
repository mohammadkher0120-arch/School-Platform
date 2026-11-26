<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * More money was applied to an invoice than it still owes.
 */
final class InvoiceOverAllocationException extends ApiException
{
    public const MESSAGE = 'The allocation exceeds the amount due on the invoice.';

    public function errorCode(): string
    {
        return 'invoice_over_allocation';
    }

    public function status(): int
    {
        return 409;
    }
}
