<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class ExamPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function view(User $user, Exam $exam): Response
    {
        return $this->groups->viewExams($user, $exam->group);
    }

    public function update(User $user, Exam $exam): Response
    {
        return $this->groups->manageExams($user, $exam->group);
    }

    public function delete(User $user, Exam $exam): Response
    {
        return $this->groups->manageExams($user, $exam->group);
    }

    public function recordMarks(User $user, Exam $exam): Response
    {
        return $this->groups->manageExams($user, $exam->group);
    }

    /** The question set, the exam paper, the attempts roster and publishing: whoever runs the group. */
    public function manage(User $user, Exam $exam): Response
    {
        return $this->groups->manageExams($user, $exam->group);
    }

    /**
     * A student reads their own attempt in any group they attend or completed.
     */
    public function viewOwnAttempt(User $user, Exam $exam): Response
    {
        if (! $user->hasPermission('exams.take') || $this->scope->studentId($user) === null) {
            return Response::deny();
        }

        return $this->groups->member($user, $exam->group, 'exams.view');
    }

    /**
     * Starting an exam needs an active enrollment, like handing in homework.
     */
    public function take(User $user, Exam $exam): Response
    {
        $access = $this->viewOwnAttempt($user, $exam);
        if ($access->denied()) {
            return $access;
        }

        return $this->scope->activelyAttends($user, $exam->group)
            ? Response::allow()
            : Response::deny('Only students actively enrolled in the group can take its exams.');
    }

    /** The student's exams across their groups. */
    public function viewOwnList(User $user): Response
    {
        return $user->hasPermission('exams.take') ? Response::allow() : Response::deny();
    }

    /** Handed-in attempts waiting for grading in the groups the account runs. */
    public function viewGradingQueue(User $user): Response
    {
        return $user->hasPermission('exams.manage') ? Response::allow() : Response::deny();
    }
}
