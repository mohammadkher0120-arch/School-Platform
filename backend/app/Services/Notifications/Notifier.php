<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Jobs\DeliverNotifications;
use App\Models\Exam;
use App\Models\GroupMaterial;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Invoice;

/**
 * The six events that notify students. Each queues one delivery job once the surrounding transaction commits, so a
 * rolled-back change never notifies anybody.
 */
final class Notifier
{
    public function materialPublished(GroupMaterial $material): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::MaterialPublished, 'material:'.$material->id,
            'محاضرة جديدة', $material->title,
            ['group_id' => $material->group_id, 'material_id' => $material->id],
            groupId: $material->group_id,
        ));
    }

    public function homeworkAssigned(HomeworkAssignment $assignment): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::HomeworkAssigned, 'homework:'.$assignment->id,
            'وظيفة جديدة', $assignment->title.' — موعد التسليم '.$assignment->due_at->toDateString(),
            ['group_id' => $assignment->group_id, 'assignment_id' => $assignment->id],
            groupId: $assignment->group_id,
        ));
    }

    /**
     * A re-grade notifies again: the grading time is part of the dedupe key.
     */
    public function homeworkGraded(HomeworkSubmission $submission): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::HomeworkGraded, 'submission:'.$submission->id.':'.$submission->graded_at?->getTimestamp(),
            'تم تصحيح وظيفتك', $submission->score === null ? 'اطّلع على ملاحظات الأستاذ.' : 'الدرجة: '.$submission->score,
            ['assignment_id' => $submission->assignment_id, 'submission_id' => $submission->id],
            studentIds: [$submission->student_id],
        ));
    }

    /**
     * @param  list<int>  $studentIds
     */
    public function markedAbsent(GroupSession $session, array $studentIds): void
    {
        if ($studentIds === []) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::AttendanceAbsent, 'session:'.$session->id,
            'تسجيل غياب', 'سُجّل غيابك عن جلسة '.$session->session_date->toDateString(),
            ['group_id' => $session->group_id, 'session_id' => $session->id],
            studentIds: $studentIds,
        ));
    }

    /**
     * @param  list<int>  $studentIds
     */
    public function examGraded(Exam $exam, array $studentIds): void
    {
        if ($studentIds === []) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::ExamGraded, 'exam:'.$exam->id,
            'نتيجة امتحان', $exam->title,
            ['group_id' => $exam->group_id, 'exam_id' => $exam->id],
            studentIds: $studentIds,
        ));
    }

    public function invoiceIssued(Invoice $invoice): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::InvoiceIssued, 'invoice:'.$invoice->id,
            'فاتورة جديدة', $invoice->invoice_number.' — '.$invoice->total_amount,
            ['invoice_id' => $invoice->id],
            studentIds: [$invoice->student_id],
        ));
    }

    private function dispatch(DeliverNotifications $job): void
    {
        dispatch($job)->afterCommit();
    }
}
