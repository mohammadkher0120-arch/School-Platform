<?php

namespace App\Notifications;

class InvoiceIssued extends GuardianNotification
{
    public function __construct(
        private readonly int $invoiceId,
        private readonly int $studentId,
        private readonly string $studentName,
        private readonly string $number,
        private readonly string $total,
        private readonly string $currency,
        private readonly string $dueDate,
    ) {}

    public function kind(): string
    {
        return 'finance.invoice_issued';
    }

    public function dedupeKey(): string
    {
        return "invoice:{$this->invoiceId}";
    }

    protected function content(): array
    {
        return [
            'title' => 'فاتورة جديدة',
            'body' => "صدرت الفاتورة {$this->number} للطالب {$this->studentName} بمبلغ {$this->total} {$this->currency}، تستحق في {$this->dueDate}.",
            'data' => ['student_id' => $this->studentId, 'invoice_id' => $this->invoiceId, 'invoice_number' => $this->number],
        ];
    }
}
