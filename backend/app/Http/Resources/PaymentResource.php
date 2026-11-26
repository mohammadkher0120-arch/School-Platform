<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Payment;
use App\Services\Finance\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Payment
 */
final class PaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $totals = $this->getAttribute('allocated_amount') !== null;

        return [
            'id' => $this->id,
            'receipt_number' => $this->receipt_number,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn (): array => StudentSummary::of($this->student)),
            'amount' => $this->amount,
            'method' => $this->method->value,
            'reference' => $this->reference,
            'notes' => $this->notes,
            'paid_on' => $this->paid_on->toDateString(),
            'allocated_amount' => $this->when($totals, fn (): string => Money::format(Money::of($this->getAttribute('allocated_amount')))),
            'refunded_amount' => $this->when($totals, fn (): string => Money::format(Money::of($this->getAttribute('refunded_amount')))),
            'unallocated_amount' => $this->when($totals, fn (): string => Money::format(Money::of($this->amount)
                ->minus(Money::of($this->getAttribute('allocated_amount')))
                ->minus(Money::of($this->getAttribute('refunded_unallocated'))))),
            'allocations' => $this->whenLoaded('allocations', fn (): array => $this->allocations->map(static fn ($allocation): array => [
                'id' => $allocation->id, 'invoice_id' => $allocation->invoice_id,
                'invoice_number' => $allocation->relationLoaded('invoice') ? $allocation->invoice->invoice_number : null,
                'amount' => $allocation->amount,
            ])->all()),
            'refunds' => $this->whenLoaded('refunds', fn (): array => $this->refunds->map(static fn ($refund): array => [
                'id' => $refund->id, 'refund_number' => $refund->refund_number, 'invoice_id' => $refund->invoice_id,
                'amount' => $refund->amount, 'reason' => $refund->reason,
            ])->all()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
