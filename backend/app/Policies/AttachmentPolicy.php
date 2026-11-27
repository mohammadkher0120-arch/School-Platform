<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Attachment;
use App\Models\Group;
use App\Models\User;
use App\Services\Access\AccessScope;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\Response;

/**
 * A file follows the record it belongs to: homework files are read by the group's members and changed by whoever runs
 * the group; a submission's or an attempt's files belong to that student and whoever runs the group; an exam paper
 * is read by the group's students once the exam opened.
 */
final class AttachmentPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function download(User $user, Attachment $attachment): Response
    {
        return match (true) {
            $attachment->assignment_id !== null => $this->groups->viewHomework($user, $attachment->assignment->group),
            $attachment->submission_id !== null => $this->ownOrRunner($user, $attachment->submission->student_id, $attachment->group(), 'homework.manage', 'homework.submit'),
            $attachment->exam_id !== null => $this->examPaper($user, $attachment),
            default => $this->ownOrRunner($user, $attachment->attempt->student_id, $attachment->group(), 'exams.manage', 'exams.take'),
        };
    }

    public function delete(User $user, Attachment $attachment): Response
    {
        return match (true) {
            $attachment->assignment_id !== null => $this->groups->manageHomework($user, $attachment->assignment->group),
            $attachment->exam_id !== null => $this->groups->manageExams($user, $attachment->exam->group),
            $attachment->submission_id !== null => $this->ownOnly($user, $attachment->submission->student_id, $attachment->group(), 'homework.manage', 'homework.submit'),
            default => $this->ownOnly($user, $attachment->attempt->student_id, $attachment->group(), 'exams.manage', 'exams.take'),
        };
    }

    private function examPaper(User $user, Attachment $attachment): Response
    {
        $exam = $attachment->exam;
        if ($this->scope->canRunGroup($user, $exam->group)) {
            return $this->groups->manageExams($user, $exam->group);
        }
        $access = $this->groups->viewExams($user, $exam->group);
        if ($access->denied()) {
            return $access;
        }

        return $exam->opens_at !== null && CarbonImmutable::now()->greaterThanOrEqualTo($exam->opens_at)
            ? Response::allow()
            : Response::deny('The exam paper is available once the exam opens.');
    }

    private function ownOrRunner(User $user, int $studentId, Group $group, string $manage, string $own): Response
    {
        if ($user->hasPermission($own) && $this->scope->studentId($user) === $studentId) {
            return Response::allow();
        }

        return $user->hasPermission($manage) ? $this->groups->runner($user, $group, $manage) : Response::denyAsNotFound();
    }

    /** Only the student may remove their own file; whoever runs the group may read it but not remove it. */
    private function ownOnly(User $user, int $studentId, Group $group, string $manage, string $own): Response
    {
        if ($user->hasPermission($own) && $this->scope->studentId($user) === $studentId) {
            return Response::allow();
        }

        return $user->hasPermission($manage) && $this->groups->runner($user, $group, $manage)->allowed() ? Response::deny() : Response::denyAsNotFound();
    }
}
