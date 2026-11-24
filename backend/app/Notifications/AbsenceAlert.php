<?php

namespace App\Notifications;

class AbsenceAlert extends GuardianNotification
{
    public function __construct(private readonly int $studentId, private readonly string $studentName, private readonly string $date) {}

    public function kind(): string
    {
        return 'attendance.absence';
    }

    public function dedupeKey(): string
    {
        return "absence:{$this->studentId}:{$this->date}";
    }

    protected function content(): array
    {
        return [
            'title' => 'تنبيه غياب',
            'body' => "تغيب الطالب {$this->studentName} بتاريخ {$this->date}.",
            'data' => ['student_id' => $this->studentId, 'date' => $this->date],
        ];
    }
}
