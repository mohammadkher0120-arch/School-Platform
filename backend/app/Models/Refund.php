<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $refund_number
 * @property int $payment_id
 * @property int|null $invoice_id
 * @property string $amount
 * @property string $reason
 */
class Refund extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'invoice_id', 'amount', 'reason', 'refunded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
