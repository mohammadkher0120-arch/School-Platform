<?php

namespace App\Notifications;

class InvoiceOverdue extends GuardianNotification
{
    /**
     * @param  int  $window  The reminder window: a guardian gets one reminder per invoice per window
     */
    public function __construct(
        private readonly int $invoiceId,
        private readonly int $studentId,
        private readonly string $studentName,
        private readonly string $number,
        private readonly string $due,
        private readonly string $currency,
        private readonly string $dueDate,
        private readonly int $window,
    ) {}

    public function kind(): string
    {
        return 'finance.invoice_overdue';
    }

    public function dedupeKey(): string
    {
        return "overdue:{$this->invoiceId}:{$this->window}";
    }

    protected function content(): array
    {
        return [
            'title' => 'تذكير بفاتورة مستحقة',
            'body' => "الفاتورة {$this->number} للطالب {$this->studentName} متأخرة منذ {$this->dueDate}، والمبلغ المتبقي {$this->due} {$this->currency}.",
            'data' => ['student_id' => $this->studentId, 'invoice_id' => $this->invoiceId, 'invoice_number' => $this->number],
        ];
    }
}
