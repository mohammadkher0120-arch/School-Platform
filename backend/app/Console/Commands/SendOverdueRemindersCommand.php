<?php

namespace App\Console\Commands;

use App\Jobs\SendOverdueInvoiceReminder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendOverdueRemindersCommand extends Command
{
    protected $signature = 'school:send-overdue-reminders';

    protected $description = 'Queue a reminder for every issued invoice that is past due and not fully paid';

    public function handle(): int
    {
        $queued = 0;
        DB::table('public.invoices as invoice')->where('invoice.status', 'issued')->where('invoice.due_date', '<', now()->toDateString())
            ->whereRaw(SendOverdueInvoiceReminder::DUE.' > 0')->orderBy('invoice.id')->select('invoice.id')
            ->chunkById(500, function ($invoices) use (&$queued): void {
                foreach ($invoices as $invoice) {
                    SendOverdueInvoiceReminder::dispatch((int) $invoice->id);
                    $queued++;
                }
            }, 'invoice.id', 'id');
        $this->info("Queued {$queued} overdue invoice reminders.");

        return self::SUCCESS;
    }
}
