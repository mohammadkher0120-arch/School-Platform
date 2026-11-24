<?php

namespace App\Jobs;

use App\Notifications\InvoiceIssued;
use App\Services\Notifications\GuardianNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Tells the guardians of a student that an invoice was issued. A void or free invoice notifies nobody.
 */
class NotifyInvoiceIssued implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $invoiceId)
    {
        $this->afterCommit();
    }

    public function handle(GuardianNotifier $notifier): void
    {
        $invoice = DB::table('public.invoices as invoice')->join('public.students as student', 'student.id', '=', 'invoice.student_id')
            ->where('invoice.id', $this->invoiceId)->where('invoice.status', 'issued')->where('invoice.total', '>', 0)
            ->first(['invoice.id', 'invoice.student_id', 'invoice.invoice_number', 'invoice.total', 'invoice.currency_code', 'invoice.due_date', 'student.name_ar']);
        if ($invoice === null) {
            return;
        }

        $notifier->notifyGuardiansOf((int) $invoice->student_id, fn (): InvoiceIssued => new InvoiceIssued(
            (int) $invoice->id, (int) $invoice->student_id, $invoice->name_ar, $invoice->invoice_number, $invoice->total, $invoice->currency_code, $invoice->due_date,
        ));
    }
}
