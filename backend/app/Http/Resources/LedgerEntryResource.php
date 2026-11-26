<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LedgerEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LedgerEntry
 */
final class LedgerEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'entry_type' => $this->entry_type,
            'direction' => $this->direction,
            'amount' => $this->amount,
            'running_balance' => $this->running_balance,
            'invoice_id' => $this->invoice_id,
            'payment_id' => $this->payment_id,
            'refund_id' => $this->refund_id,
            'description' => $this->description,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
