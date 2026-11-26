<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Invoice;
use App\Services\Finance\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Invoice
 */
final class InvoiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $paid = Money::of($this->net_paid);

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'student_id' => $this->student_id,
            'student' => $this->whenLoaded('student', fn (): array => StudentSummary::of($this->student)),
            'enrollment_id' => $this->enrollment_id,
            'status' => $this->status->value,
            'total_amount' => $this->total_amount,
            'amount_paid' => Money::format($paid),
            'balance_due' => $this->status->value === 'void' ? '0.00' : Money::format(Money::of($this->total_amount)->minus($paid)),
            'due_date' => $this->due_date?->toDateString(),
            'notes' => $this->notes,
            'lines' => $this->whenLoaded('lines', fn (): array => $this->lines->map(static fn ($line): array => [
                'id' => $line->id, 'description' => $line->description, 'amount' => $line->amount,
            ])->all()),
            'allocations' => $this->whenLoaded('allocations', fn (): array => $this->allocations->map(static fn ($allocation): array => [
                'id' => $allocation->id, 'payment_id' => $allocation->payment_id, 'amount' => $allocation->amount,
                'created_at' => $allocation->created_at?->toIso8601String(),
            ])->all()),
            'refunds' => $this->whenLoaded('refunds', fn (): array => $this->refunds->map(static fn ($refund): array => [
                'id' => $refund->id, 'refund_number' => $refund->refund_number, 'payment_id' => $refund->payment_id,
                'amount' => $refund->amount, 'reason' => $refund->reason, 'created_at' => $refund->created_at?->toIso8601String(),
            ])->all()),
            'voided_at' => $this->voided_at?->toIso8601String(),
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
