<?php

namespace App\Notifications;

class ResultsPublished extends GuardianNotification
{
    public function __construct(
        private readonly int $publicationId,
        private readonly int $studentId,
        private readonly string $studentName,
        private readonly string $period,
    ) {}

    public function kind(): string
    {
        return 'results.published';
    }

    public function dedupeKey(): string
    {
        return "results:{$this->publicationId}:{$this->studentId}";
    }

    protected function content(): array
    {
        return [
            'title' => 'نشر النتائج',
            'body' => "نُشرت نتائج الطالب {$this->studentName} ({$this->period}).",
            'data' => ['student_id' => $this->studentId, 'result_publication_id' => $this->publicationId],
        ];
    }
}
