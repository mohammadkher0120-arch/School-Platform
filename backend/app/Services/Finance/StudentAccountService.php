<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\LedgerEntry;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Keyset;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's financial position, read from the ledger the database writes. A positive balance is owed by the student.
 */
final class StudentAccountService
{
    /**
     * @return array{invoiced: string, paid: string, refunded: string, balance: string, unallocated_credit: string}
     */
    public function summary(Student $student): array
    {
        $totals = DB::selectOne(<<<'SQL'
            SELECT
                COALESCE((SELECT sum(total_amount) FROM invoices WHERE student_id = :s1 AND status <> 'void'), 0) AS invoiced,
                COALESCE((SELECT sum(amount) FROM payments WHERE student_id = :s2), 0) AS paid,
                COALESCE((SELECT sum(r.amount) FROM refunds r JOIN payments p ON p.id = r.payment_id WHERE p.student_id = :s3), 0) AS refunded,
                COALESCE((SELECT sum(CASE direction WHEN 'debit' THEN amount ELSE -amount END) FROM ledger_entries WHERE student_id = :s4), 0) AS balance,
                COALESCE((SELECT sum(p.amount
                    - COALESCE((SELECT sum(a.amount) FROM payment_allocations a WHERE a.payment_id = p.id), 0)
                    - COALESCE((SELECT sum(r.amount) FROM refunds r WHERE r.payment_id = p.id AND r.invoice_id IS NULL), 0))
                  FROM payments p WHERE p.student_id = :s5), 0) AS unallocated
            SQL, ['s1' => $student->id, 's2' => $student->id, 's3' => $student->id, 's4' => $student->id, 's5' => $student->id]);

        return [
            'invoiced' => Money::format(Money::of($totals->invoiced)),
            'paid' => Money::format(Money::of($totals->paid)),
            'refunded' => Money::format(Money::of($totals->refunded)),
            'balance' => Money::format(Money::of($totals->balance)),
            'unallocated_credit' => Money::format(Money::of($totals->unallocated)),
        ];
    }

    /**
     * One keyset page of the ledger, oldest first, each entry with the balance after it.
     *
     * @return Collection<int, LedgerEntry>
     */
    public function statement(Student $student, ?int $afterId): Collection
    {
        $running = LedgerEntry::query()
            ->select('ledger_entries.*')
            ->selectRaw("sum(CASE direction WHEN 'debit' THEN amount ELSE -amount END) OVER (ORDER BY id) AS running_balance")
            ->where('student_id', $student->id);

        return LedgerEntry::query()->fromSub($running, 'ledger_entries')
            ->when($afterId !== null, fn ($q) => $q->where('id', '>', $afterId))
            ->orderBy('id')
            ->limit(Keyset::PAGE_SIZE + 1)
            ->get();
    }

    /**
     * Everything a student sees about their own money.
     *
     * @return array{summary: array<string, string>, invoices: Collection<int, Invoice>, payments: Collection<int, Payment>}
     */
    public function overview(Student $student): array
    {
        return [
            'summary' => $this->summary($student),
            'invoices' => InvoiceService::withNetPaid()->with('lines')->where('student_id', $student->id)
                ->where('status', '<>', InvoiceStatus::Void->value)->orderByDesc('id')->get(),
            'payments' => Payment::query()->where('student_id', $student->id)->orderByDesc('id')->get(),
        ];
    }
}
