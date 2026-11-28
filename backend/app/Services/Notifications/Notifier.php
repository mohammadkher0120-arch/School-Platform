<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationType;
use App\Jobs\DeliverNotifications;
use App\Models\Announcement;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Group;
use App\Models\GroupMaterial;
use App\Models\GroupSession;
use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\InstituteProfile;
use App\Models\Invoice;
use App\Support\InstituteClock;
use Carbon\CarbonImmutable;

/**
 * The events that notify students, and the hand-ins that notify the group's teacher. Each queues one delivery job
 * once the surrounding transaction commits, so a rolled-back change never notifies anybody.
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
            'وظيفة جديدة', $assignment->title.' — موعد التسليم '.$this->localDate($assignment->due_at),
            ['group_id' => $assignment->group_id, 'assignment_id' => $assignment->id],
            groupId: $assignment->group_id,
        ));
    }

    /** A student handed in homework for the first time: the group's teacher hears of it. */
    public function homeworkSubmitted(HomeworkSubmission $submission, HomeworkAssignment $assignment, string $studentName): void
    {
        $teacherUserId = $this->teacherUserId($assignment->group);
        if ($teacherUserId === null) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::HomeworkSubmitted, 'submission:'.$submission->id,
            'تسليم وظيفة', $studentName.' سلّم «'.$assignment->title.'»',
            ['group_id' => $assignment->group_id, 'assignment_id' => $assignment->id, 'submission_id' => $submission->id],
            userIds: [$teacherUserId],
        ));
    }

    /**
     * The student learns the result once it is published. A re-grade after publishing notifies again: the grading
     * time is part of the dedupe key.
     */
    public function homeworkGraded(HomeworkSubmission $submission): void
    {
        $assignment = $submission->assignment()->first(['id', 'group_id', 'title', 'max_score']);
        $title = '«'.($assignment->title ?? '').'»';
        $body = $submission->score === null
            ? $title.' — اطّلع على ملاحظات المدرّس.'
            : $title.' — درجتك '.$this->number($submission->score).($assignment?->max_score !== null ? ' من '.$this->number($assignment->max_score) : '');
        $this->dispatch(new DeliverNotifications(
            NotificationType::HomeworkGraded, 'submission:'.$submission->id.':'.$submission->graded_at?->getTimestamp(),
            'نتيجة وظيفة', $body,
            ['assignment_id' => $submission->assignment_id, 'submission_id' => $submission->id] + ($assignment === null ? [] : ['group_id' => $assignment->group_id]),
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

    /** An online exam was set: every student of the group learns when it opens. */
    public function examScheduled(Exam $exam): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::ExamScheduled, 'exam:'.$exam->id,
            'امتحان جديد', $exam->title.' — يبدأ '.$this->localDateTime($exam->opens_at).' ومدته '.$exam->duration_minutes.' دقيقة',
            ['group_id' => $exam->group_id, 'exam_id' => $exam->id],
            groupId: $exam->group_id,
        ));
    }

    /** A student handed in an online exam (or its time ran out): the group's teacher hears of it. */
    public function examSubmitted(ExamAttempt $attempt, Exam $exam, string $studentName): void
    {
        $teacherUserId = $this->teacherUserId($exam->group);
        if ($teacherUserId === null) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::ExamSubmitted, 'attempt:'.$attempt->id,
            'تسليم امتحان', $studentName.' أنهى «'.$exam->title.'»',
            ['group_id' => $exam->group_id, 'exam_id' => $exam->id, 'attempt_id' => $attempt->id],
            userIds: [$teacherUserId],
        ));
    }

    /**
     * Published results. The publication time is part of the dedupe key so a later grade notifies its student too.
     *
     * @param  list<int>  $studentIds
     */
    public function examGraded(Exam $exam, array $studentIds, string $round = ''): void
    {
        if ($studentIds === []) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::ExamGraded, 'exam:'.$exam->id.($round === '' ? '' : ':'.$round),
            'نتيجة امتحان', 'نُشرت نتيجة «'.$exam->title.'». اطّلع على درجتك.',
            ['group_id' => $exam->group_id, 'exam_id' => $exam->id],
            studentIds: $studentIds,
        ));
    }

    public function invoiceIssued(Invoice $invoice): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::InvoiceIssued, 'invoice:'.$invoice->id,
            'فاتورة جديدة', $invoice->invoice_number.' — '.$invoice->total_amount.' '.(InstituteProfile::query()->value('currency_code') ?? ''),
            ['invoice_id' => $invoice->id],
            studentIds: [$invoice->student_id],
        ));
    }

    /**
     * @param  list<int>  $userIds
     */
    public function announcement(Announcement $announcement, array $userIds): void
    {
        if ($userIds === []) {
            return;
        }
        $this->dispatch(new DeliverNotifications(
            NotificationType::Announcement, 'announcement:'.$announcement->id,
            'إعلان: '.mb_substr($announcement->title, 0, 180), mb_substr($announcement->body, 0, 300),
            ['announcement_id' => $announcement->id] + ($announcement->group_id === null ? [] : ['group_id' => $announcement->group_id]),
            userIds: $userIds,
        ));
    }

    /** A seat was taken for the student in a group. */
    public function enrolled(Enrollment $enrollment, Group $group): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::EnrollmentCreated, 'enrollment:'.$enrollment->id,
            'تسجيل في مجموعة', 'سُجّلت في «'.$group->name.'» من دورة «'.($group->course->name ?? '').'». تجد محاضراتها ودردشتها في «دوراتي».',
            ['group_id' => $group->id, 'enrollment_id' => $enrollment->id],
            studentIds: [$enrollment->student_id],
        ));
    }

    /** The student completed the course: the certificate is ready. */
    public function courseCompleted(Enrollment $enrollment, Group $group): void
    {
        $this->dispatch(new DeliverNotifications(
            NotificationType::CourseCompleted, 'completed:'.$enrollment->id,
            'إتمام دورة', 'أتممت دورة «'.($group->course->name ?? $group->name).'» بنجاح. شهادتك جاهزة للطباعة.',
            ['group_id' => $group->id, 'enrollment_id' => $enrollment->id],
            studentIds: [$enrollment->student_id],
        ));
    }

    /** «8.5» rather than «8.50». */
    private function number(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }

    private function teacherUserId(Group $group): ?int
    {
        $userId = $group->teacher()->value('user_id');

        return $userId === null ? null : (int) $userId;
    }

    /** Dates in a notification read in the institute's time zone, the one people meet in. */
    private function localDate(?CarbonImmutable $moment): string
    {
        return $moment?->setTimezone(InstituteClock::timezone())->toDateString() ?? '';
    }

    private function localDateTime(?CarbonImmutable $moment): string
    {
        return $moment?->setTimezone(InstituteClock::timezone())->format('Y-m-d H:i') ?? '';
    }

    private function dispatch(DeliverNotifications $job): void
    {
        dispatch($job)->afterCommit();
    }
}
