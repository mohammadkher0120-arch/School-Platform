<?php

namespace App\Services\Finance;

use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The financial position of a student, read from the append-only ledger and the payment documents.
 */
class StudentAccount
{
    /**
     * balance is what the family owes in total (negative when the school holds credit). It is the ledger's
     * debits minus credits. unapplied_credit is money received that is not applied to any invoice.
     *
     * @return array{currency_code: string|null, balance: string, outstanding: string, unapplied_credit: string}
     */
    public function balance(int $studentId): array
    {
        $ledger = DB::table('public.ledger_entries')->where('student_id', $studentId)
            ->selectRaw("coalesce(sum(case when direction = 'debit' then amount else -amount end), 0) as balance, max(currency_code) as currency")->first();
        $outstanding = DB::table('public.invoices as invoice')->where('invoice.student_id', $studentId)->where('invoice.status', 'issued')
            ->selectRaw('coalesce(sum(invoice.total - (coalesce((select sum(amount) from public.payment_allocations where invoice_id = invoice.id), 0) - coalesce((select sum(amount) from public.refunds where invoice_id = invoice.id), 0))), 0) as due')
            ->value('due');
        $received = DB::table('public.payments')->where('student_id', $studentId)->sum('amount') ?: 0;
        $allocated = DB::table('public.payment_allocations as allocation')->join('public.payments as payment', 'payment.id', '=', 'allocation.payment_id')
            ->where('payment.student_id', $studentId)->sum('allocation.amount') ?: 0;
        $refundedUnapplied = DB::table('public.refunds as refund')->join('public.payments as payment', 'payment.id', '=', 'refund.payment_id')
            ->where('payment.student_id', $studentId)->whereNull('refund.invoice_id')->sum('refund.amount') ?: 0;

        return [
            'currency_code' => $ledger->currency,
            'balance' => (string) BigDecimal::of($ledger->balance)->toScale(2),
            'outstanding' => (string) BigDecimal::of($outstanding)->toScale(2),
            'unapplied_credit' => (string) BigDecimal::of($received)->minus($allocated)->minus($refundedUnapplied)->toScale(2),
        ];
    }

    /**
     * Ledger entries of a student in posting order, with the running balance after each entry.
     */
    public function statement(int $studentId, ?int $afterId, int $limit): Collection
    {
        return DB::query()->fromSub(
            DB::table('public.ledger_entries')->where('student_id', $studentId)->selectRaw(
                "id, entry_type, direction, amount, currency_code, invoice_id, payment_id, refund_id, description, created_at, sum(case when direction = 'debit' then amount else -amount end) over (order by id) as balance"
            ),
            'entry',
        )->when($afterId !== null, fn ($query) => $query->where('id', '>', $afterId))->orderBy('id')->limit($limit)->get();
    }
}
