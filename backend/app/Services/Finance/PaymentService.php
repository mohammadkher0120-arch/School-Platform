<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Exceptions\ConflictException;
use App\Exceptions\InvoiceOverAllocationException;
use App\Exceptions\PaymentOverAllocationException;
use App\Exceptions\RefundExceedsAvailableException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Refund;
use App\Models\User;
use App\Support\InstituteClock;
use App\Support\Keyset;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Receipts, their allocation to invoices and refunds. The payment row is locked while its remaining amount is worked
 * out, so concurrent allocations or refunds of one payment are serialized; the database triggers repeat every check.
 */
final class PaymentService
{
    /**
     * @param  array{after_id: int|null, student_id: string|null}  $filters
     * @return Collection<int, Payment>
     */
    public function list(array $filters): Collection
    {
        $query = $this->withTotals()->with('student')
            ->when($filters['student_id'] !== null, fn (Builder $q) => $q->where('student_id', (int) $filters['student_id']));
        Keyset::apply($query, $filters['after_id'], 'payments', ['id' => 'desc']);

        return $query->get();
    }

    public function find(int $id): Payment
    {
        return $this->withTotals()->with(['student', 'allocations.invoice:id,invoice_number', 'refunds'])->findOrFail($id);
    }

    /**
     * Record a receipt and, optionally, apply it: to the given invoices, or automatically to the oldest open ones.
     *
     * @param  array{student_id: int, amount: string, method: string, reference?: string|null, notes?: string|null, paid_on?: string|null}  $attributes
     * @param  list<array{invoice_id: int, amount: string}>|null  $allocations
     */
    public function record(User $receiver, array $attributes, ?array $allocations, bool $autoAllocate): Payment
    {
        $payment = DB::transaction(function () use ($receiver, $attributes, $allocations, $autoAllocate): Payment {
            $payment = Payment::query()->create([...$attributes, 'paid_on' => $attributes['paid_on'] ?? InstituteClock::today()->toDateString(), 'received_by' => $receiver->id]);
            if ($allocations !== null) {
                $this->applyAllocations($payment, $receiver, $allocations);
            } elseif ($autoAllocate) {
                $this->applyAutomatically($payment, $receiver);
            }

            return $payment;
        });

        return $this->find($payment->id);
    }

    /**
     * @param  list<array{invoice_id: int, amount: string}>|null  $allocations  null applies the remainder automatically
     */
    public function allocate(Payment $payment, User $actor, ?array $allocations): Payment
    {
        DB::transaction(function () use ($payment, $actor, $allocations): void {
            $allocations === null ? $this->applyAutomatically($payment, $actor) : $this->applyAllocations($payment, $actor, $allocations);
        });

        return $this->find($payment->id);
    }

    public function refund(Payment $payment, User $actor, string $amount, string $reason, ?int $invoiceId): Payment
    {
        DB::transaction(function () use ($payment, $actor, $amount, $reason, $invoiceId): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $requested = Money::of($amount);
            $available = $invoiceId === null
                ? $this->unallocated($locked)
                : Money::of($locked->allocations()->where('invoice_id', $invoiceId)->sum('amount'))
                    ->minus(Money::of($locked->refunds()->where('invoice_id', $invoiceId)->sum('amount')));
            if ($requested->isGreaterThan($available)) {
                throw new RefundExceedsAvailableException(['payment_id' => $locked->id, 'invoice_id' => $invoiceId]);
            }
            Refund::query()->create([
                'payment_id' => $locked->id,
                'invoice_id' => $invoiceId,
                'amount' => Money::format($requested),
                'reason' => $reason,
                'refunded_by' => $actor->id,
            ]);
        });

        return $this->find($payment->id);
    }

    /**
     * @param  list<array{invoice_id: int, amount: string}>  $allocations
     */
    private function applyAllocations(Payment $payment, User $actor, array $allocations): void
    {
        $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
        $requested = array_reduce($allocations, static fn (BigDecimal $sum, array $a): BigDecimal => $sum->plus(Money::of($a['amount'])), BigDecimal::zero());
        if ($requested->isGreaterThan($this->unallocated($locked))) {
            throw new PaymentOverAllocationException(['payment_id' => $locked->id]);
        }
        foreach ($allocations as $allocation) {
            $invoice = InvoiceService::withNetPaid()->lockForUpdate()->findOrFail($allocation['invoice_id']);
            $context = ['payment_id' => $locked->id, 'invoice_id' => $invoice->id];
            if ($invoice->student_id !== $locked->student_id || $invoice->status === InvoiceStatus::Void) {
                throw new ConflictException('The payment can only be applied to an open invoice of the same student.', 'allocation_target_invalid', $context);
            }
            $amount = Money::of($allocation['amount']);
            if ($amount->isGreaterThan(Money::of($invoice->total_amount)->minus(Money::of($invoice->net_paid)))) {
                throw new InvoiceOverAllocationException($context);
            }
            $this->insertAllocation($locked, $invoice, $amount, $actor);
        }
    }

    /**
     * Apply what is left on the payment to the student's open invoices, earliest due first.
     */
    private function applyAutomatically(Payment $payment, User $actor): void
    {
        $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
        $remaining = $this->unallocated($locked);
        $invoices = InvoiceService::withNetPaid()
            ->where('student_id', $locked->student_id)
            ->whereIn('status', [InvoiceStatus::Issued->value, InvoiceStatus::PartiallyPaid->value])
            ->orderByRaw('due_date ASC NULLS LAST')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
        foreach ($invoices as $invoice) {
            if (! $remaining->isPositive()) {
                break;
            }
            $amount = BigDecimal::min($remaining, Money::of($invoice->total_amount)->minus(Money::of($invoice->net_paid)));
            if ($amount->isPositive()) {
                $this->insertAllocation($locked, $invoice, $amount, $actor);
                $remaining = $remaining->minus($amount);
            }
        }
    }

    private function insertAllocation(Payment $payment, Invoice $invoice, BigDecimal $amount, User $actor): void
    {
        PaymentAllocation::query()->create([
            'payment_id' => $payment->id,
            'invoice_id' => $invoice->id,
            'amount' => Money::format($amount),
            'created_by' => $actor->id,
        ]);
    }

    /**
     * What is left on the payment: its amount minus allocations and refunds of the unallocated part.
     */
    private function unallocated(Payment $payment): BigDecimal
    {
        return Money::of($payment->amount)
            ->minus(Money::of($payment->allocations()->sum('amount')))
            ->minus(Money::of($payment->refunds()->whereNull('invoice_id')->sum('amount')));
    }

    /**
     * @return Builder<Payment>
     */
    private function withTotals(): Builder
    {
        return Payment::query()->select('payments.*')
            ->selectRaw('(SELECT COALESCE(sum(amount), 0) FROM payment_allocations WHERE payment_id = payments.id) AS allocated_amount')
            ->selectRaw('(SELECT COALESCE(sum(amount), 0) FROM refunds WHERE payment_id = payments.id) AS refunded_amount')
            ->selectRaw('(SELECT COALESCE(sum(amount), 0) FROM refunds WHERE payment_id = payments.id AND invoice_id IS NULL) AS refunded_unallocated');
    }
}
