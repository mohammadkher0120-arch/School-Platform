<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ExamAttempt;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class ExamAttemptPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    /** The student who sits it, or whoever runs the group. Another student's attempt is not acknowledged to exist. */
    public function view(User $user, ExamAttempt $attempt): Response
    {
        if ($this->isOwner($user, $attempt)) {
            return Response::allow();
        }

        return $user->hasPermission('exams.manage')
            ? $this->groups->runner($user, $attempt->exam->group, 'exams.manage')
            : Response::denyAsNotFound();
    }

    /** Answering, uploading answer sheets and handing in: only the student who sits it. */
    public function answer(User $user, ExamAttempt $attempt): Response
    {
        if ($this->isOwner($user, $attempt)) {
            return Response::allow();
        }

        return $user->hasPermission('exams.manage')
            ? ($this->groups->runner($user, $attempt->exam->group, 'exams.manage')->allowed() ? Response::deny() : Response::denyAsNotFound())
            : Response::denyAsNotFound();
    }

    public function grade(User $user, ExamAttempt $attempt): Response
    {
        return $this->groups->runner($user, $attempt->exam->group, 'exams.manage');
    }

    private function isOwner(User $user, ExamAttempt $attempt): bool
    {
        return $user->hasPermission('exams.take') && $this->scope->studentId($user) === $attempt->student_id;
    }
}
