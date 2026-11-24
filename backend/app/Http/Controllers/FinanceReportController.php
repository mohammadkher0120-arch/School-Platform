<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\DeliversSpreadsheets;
use App\Http\Controllers\Concerns\RespondsWithJson;
use App\Services\Reports\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Invoice, payment and student-balance exports. Each answers with a CSV or XLSX download.
 */
class FinanceReportController extends Controller
{
    use DeliversSpreadsheets, RespondsWithJson;

    public function invoices(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, [
            'academic_year_id' => 'id', 'student_id' => 'id', 'status' => ['issued', 'void'], 'payment_status' => ['unpaid', 'partial', 'paid'], 'format' => Spreadsheet::FORMATS,
        ]);
        $paid = InvoiceController::NET_PAID;
        $query = DB::table('public.invoices as invoice')->join('public.students as student', 'student.id', '=', 'invoice.student_id')
            ->join('public.academic_years as year', 'year.id', '=', 'invoice.academic_year_id')->orderBy('invoice.id')
            ->selectRaw("invoice.invoice_number, student.student_number, student.name_ar, year.name as year_name, invoice.fee_period, invoice.status, invoice.currency_code,
                invoice.subtotal, invoice.discount_total, invoice.total, {$paid} as paid, invoice.issue_date, invoice.due_date");
        foreach (['academic_year_id', 'student_id'] as $column) {
            if ($filters[$column] !== null) {
                $query->where("invoice.$column", (int) $filters[$column]);
            }
        }
        if ($filters['status'] !== null) {
            $query->where('invoice.status', $filters['status']);
        }
        match ($filters['payment_status']) {
            'unpaid' => $query->where('invoice.status', 'issued')->where('invoice.total', '>', 0)->whereRaw("{$paid} = 0"),
            'partial' => $query->where('invoice.status', 'issued')->whereRaw("{$paid} > 0 and {$paid} < invoice.total"),
            'paid' => $query->where('invoice.status', 'issued')->whereRaw("{$paid} >= invoice.total"),
            default => null,
        };

        return $this->deliver('invoices', $filters, ['Invoice', 'Student number', 'Name (ar)', 'Academic year', 'Period', 'Status', 'Currency', 'Subtotal', 'Discount', 'Total', 'Paid', 'Due', 'Issued on', 'Due on'],
            Spreadsheet::rowsOf($query, fn (object $r): array => [
                $r->invoice_number, $r->student_number, $r->name_ar, $r->year_name, $r->fee_period, $r->status, $r->currency_code, $r->subtotal, $r->discount_total, $r->total,
                bcadd((string) $r->paid, '0', 2), $r->status === 'void' ? '0.00' : bcsub($r->total, (string) $r->paid, 2), $r->issue_date, $r->due_date,
            ]));
    }

    public function payments(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, [
            'from' => 'date', 'to' => 'date', 'student_id' => 'id', 'method' => ['cash', 'card', 'bank_transfer', 'cheque', 'other'], 'format' => Spreadsheet::FORMATS,
        ]);
        $query = DB::table('public.payments as payment')->join('public.students as student', 'student.id', '=', 'payment.student_id')->orderBy('payment.id')
            ->selectRaw('payment.receipt_number, student.student_number, student.name_ar, payment.method, payment.amount, payment.currency_code, payment.paid_on, payment.reference, payment.payer_name,
                coalesce((select sum(amount) from public.payment_allocations where payment_id = payment.id), 0) as applied,
                coalesce((select sum(amount) from public.refunds where payment_id = payment.id), 0) as refunded');
        if ($filters['from'] !== null) {
            $query->where('payment.paid_on', '>=', $filters['from']);
        }
        if ($filters['to'] !== null) {
            $query->where('payment.paid_on', '<=', $filters['to']);
        }
        if ($filters['student_id'] !== null) {
            $query->where('payment.student_id', (int) $filters['student_id']);
        }
        if ($filters['method'] !== null) {
            $query->where('payment.method', $filters['method']);
        }

        return $this->deliver('payments', $filters, ['Receipt', 'Student number', 'Name (ar)', 'Method', 'Amount', 'Currency', 'Paid on', 'Reference', 'Payer', 'Applied', 'Refunded'],
            Spreadsheet::rowsOf($query, fn (object $r): array => [
                $r->receipt_number, $r->student_number, $r->name_ar, $r->method, $r->amount, $r->currency_code, $r->paid_on, $r->reference, $r->payer_name,
                bcadd((string) $r->applied, '0', 2), bcadd((string) $r->refunded, '0', 2),
            ]));
    }

    /**
     * What each student owes, from the ledger: the balance (negative when the school holds credit), the amount due on
     * issued invoices, and money received that is not applied to an invoice.
     */
    public function balances(Request $request): StreamedResponse
    {
        $filters = $this->listQuery($request, ['position' => ['owing', 'credit'], 'format' => Spreadsheet::FORMATS]);
        $due = 'invoice.total - '.InvoiceController::NET_PAID;
        $query = DB::table('public.students as student')
            ->joinSub(DB::table('public.ledger_entries')->selectRaw("student_id, max(currency_code) as currency, sum(case when direction = 'debit' then amount else -amount end) as balance")->groupBy('student_id'), 'ledger', 'ledger.student_id', '=', 'student.id')
            ->orderBy('student.name_ar')->orderBy('student.id')
            ->selectRaw("student.student_number, student.name_ar, ledger.currency, ledger.balance,
                coalesce((select sum({$due}) from public.invoices as invoice where invoice.student_id = student.id and invoice.status = 'issued'), 0) as outstanding,
                coalesce((select sum(amount) from public.payments where student_id = student.id), 0)
                  - coalesce((select sum(allocation.amount) from public.payment_allocations as allocation join public.payments as payment on payment.id = allocation.payment_id where payment.student_id = student.id), 0)
                  - coalesce((select sum(refund.amount) from public.refunds as refund join public.payments as payment on payment.id = refund.payment_id where payment.student_id = student.id and refund.invoice_id is null), 0) as unapplied_credit");
        match ($filters['position']) {
            'owing' => $query->where('ledger.balance', '>', 0),
            'credit' => $query->where('ledger.balance', '<', 0),
            default => null,
        };

        return $this->deliver('balances', $filters, ['Student number', 'Name (ar)', 'Currency', 'Balance', 'Outstanding on invoices', 'Unapplied credit'],
            Spreadsheet::rowsOf($query, fn (object $r): array => [
                $r->student_number, $r->name_ar, $r->currency, bcadd((string) $r->balance, '0', 2), bcadd((string) $r->outstanding, '0', 2), bcadd((string) $r->unapplied_credit, '0', 2),
            ]));
    }
}
