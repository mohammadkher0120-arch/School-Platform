<?php

namespace App\Jobs;

use App\Notifications\InvoiceOverdue;
use App\Services\Notifications\GuardianNotifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Reminds the guardians of a student about an invoice that is past due and not fully paid. The reminder
 * window keeps it to one reminder per guardian per invoice per window, however often the job runs.
 */
class SendOverdueInvoiceReminder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The amount still due: the total less what is applied net of refunds. */
    public const DUE = 'invoice.total - (coalesce((select sum(amount) from public.payment_allocations where invoice_id = invoice.id), 0) - coalesce((select sum(amount) from public.refunds where invoice_id = invoice.id), 0))';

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
            ->where('invoice.id', $this->invoiceId)->where('invoice.status', 'issued')->where('invoice.due_date', '<', now()->toDateString())
            ->selectRaw('invoice.id, invoice.student_id, invoice.invoice_number, invoice.currency_code, invoice.due_date, student.name_ar, '.self::DUE.' as due')->first();
        if ($invoice === null || bccomp((string) $invoice->due, '0', 2) <= 0) {
            return;
        }

        $days = max(1, (int) config('school_notifications.overdue_reminder_every_days'));
        $window = intdiv((int) now()->timestamp, 86400 * $days);
        $notifier->notifyGuardiansOf((int) $invoice->student_id, fn (): InvoiceOverdue => new InvoiceOverdue(
            (int) $invoice->id, (int) $invoice->student_id, $invoice->name_ar, $invoice->invoice_number, bcadd((string) $invoice->due, '0', 2), $invoice->currency_code, $invoice->due_date, $window,
        ));
    }
}
