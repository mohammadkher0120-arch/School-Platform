<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * issued, partially_paid and paid are derived by the database from allocations and refunds; void is set by a person.
 */
enum InvoiceStatus: string
{
    case Issued = 'issued';
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case Void = 'void';
}
