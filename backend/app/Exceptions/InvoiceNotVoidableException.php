<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * A void was requested for an invoice that has payments or is already void.
 */
final class InvoiceNotVoidableException extends ApiException
{
    public const MESSAGE = 'Only an issued invoice with nothing paid on it can be voided. Refund its payments first.';

    public function errorCode(): string
    {
        return 'invoice_not_voidable';
    }

    public function status(): int
    {
        return 409;
    }
}
