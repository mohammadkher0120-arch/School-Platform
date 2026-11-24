<?php

namespace App\Services\Finance;

use App\Exceptions\DomainConflict;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records payments and applies them to invoices.
 *
 * A payment is money received from one student's family. It is applied to invoices of the same student, either as
 * listed by the cashier or automatically to the oldest due invoices first. Whatever is not applied stays on the
 * student's account as credit. Applications and refunds are limited by the database, whatever the caller sends.
 */
class PaymentRecorder
{
    /**
     * @param  array{student_id: int, amount: string, method: string, reference?: string|null, payer_name?: string|null, notes?: string|null, paid_on?: string|null}  $data
     * @param  list<array{invoice_id: int, amount: string}>|null  $allocations  Null applies the payment automatically
     * @return int The payment id
     */
    public function record(array $data, ?array $allocations, int $actorId): int
    {
        return DB::transaction(function () use ($data, $allocations, $actorId): int {
            $currency = DB::table('public.school_profile')->value('currency_code');
            if ($currency === null) {
                throw new DomainConflict('Set the school currency before recording payments.');
            }
            $student = DB::table('public.students')->where('id', $data['student_id'])->whereNull('deleted_at')->lockForUpdate()->first();
            abort_if($student === null, 404);

            $paymentId = (int) DB::table('public.payments')->insertGetId([
                'student_id' => $data['student_id'], 'currency_code' => $currency, 'amount' => $data['amount'], 'method' => $data['method'],
                'reference' => $data['reference'] ?? null, 'payer_name' => $data['payer_name'] ?? null, 'notes' => $data['notes'] ?? null,
                'paid_on' => $data['paid_on'] ?? now()->toDateString(), 'received_by_user_id' => $actorId,
            ]);
            $this->apply($paymentId, (int) $data['student_id'], BigDecimal::of($data['amount']), $allocations);

            return $paymentId;
        });
    }

    /**
     * Applies the unapplied part of an earlier payment.
     *
     * @param  list<array{invoice_id: int, amount: string}>|null  $allocations
     */
    public function allocate(int $paymentId, ?array $allocations): void
    {
        DB::transaction(function () use ($paymentId, $allocations): void {
            $payment = DB::table('public.payments')->where('id', $paymentId)->lockForUpdate()->first();
            abort_if($payment === null, 404);
            $available = BigDecimal::of($payment->amount)
                ->minus(DB::table('public.payment_allocations')->where('payment_id', $paymentId)->sum('amount') ?: 0)
                ->minus(DB::table('public.refunds')->where('payment_id', $paymentId)->whereNull('invoice_id')->sum('amount') ?: 0);
            if ($available->isLessThanOrEqualTo(0)) {
                throw new DomainConflict('The payment has nothing left to apply.');
            }
            $this->apply($paymentId, (int) $payment->student_id, $available, $allocations);
        });
    }

    /**
     * @param  list<array{invoice_id: int, amount: string}>|null  $allocations
     */
    private function apply(int $paymentId, int $studentId, BigDecimal $available, ?array $allocations): void
    {
        if ($allocations === []) {
            return;
        }
        $due = $this->openInvoices($studentId);
        if ($allocations === null) {
            foreach ($due as $invoice) {
                if ($available->isZero()) {
                    break;
                }
                $part = $available->isGreaterThan($invoice['due']) ? $invoice['due'] : $available;
                $this->insert($paymentId, $invoice['id'], $part);
                $available = $available->minus($part);
            }

            return;
        }

        $total = BigDecimal::zero();
        foreach ($allocations as $index => $allocation) {
            $invoice = $due[$allocation['invoice_id']] ?? null;
            if ($invoice === null) {
                throw ValidationException::withMessages(["allocations.$index.invoice_id" => 'The invoice does not belong to the student or has nothing due.']);
            }
            $amount = BigDecimal::of($allocation['amount']);
            if ($amount->isGreaterThan($invoice['due'])) {
                throw ValidationException::withMessages(["allocations.$index.amount" => 'The amount exceeds what is due on the invoice.']);
            }
            $total = $total->plus($amount);
        }
        if ($total->isGreaterThan($available)) {
            throw ValidationException::withMessages(['allocations' => 'The applied amounts exceed the payment.']);
        }
        foreach ($allocations as $allocation) {
            $this->insert($paymentId, $allocation['invoice_id'], BigDecimal::of($allocation['amount']));
        }
    }

    private function insert(int $paymentId, int $invoiceId, BigDecimal $amount): void
    {
        DB::table('public.payment_allocations')->insert(['payment_id' => $paymentId, 'invoice_id' => $invoiceId, 'amount' => (string) $amount->toScale(2)]);
    }

    /**
     * The student's issued invoices with an amount due, oldest due date first, locked in id order.
     *
     * @return array<int, array{id: int, due: BigDecimal}>
     */
    private function openInvoices(int $studentId): array
    {
        $rows = DB::table('public.invoices as invoice')->where('invoice.student_id', $studentId)->where('invoice.status', 'issued')
            ->selectRaw('invoice.id, invoice.due_date, invoice.total - (coalesce((select sum(amount) from public.payment_allocations where invoice_id = invoice.id), 0) - coalesce((select sum(amount) from public.refunds where invoice_id = invoice.id), 0)) as due')
            ->orderBy('invoice.id')->lockForUpdate()->get();
        $open = [];
        foreach ($rows->sortBy([['due_date', 'asc'], ['id', 'asc']]) as $row) {
            $due = BigDecimal::of($row->due);
            if ($due->isGreaterThan(0)) {
                $open[(int) $row->id] = ['id' => (int) $row->id, 'due' => $due];
            }
        }

        return $open;
    }
}
