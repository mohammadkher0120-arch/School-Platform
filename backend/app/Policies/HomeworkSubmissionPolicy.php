<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HomeworkSubmission;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class HomeworkSubmissionPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    /** The student who handed it in, or whoever runs the group. */
    public function download(User $user, HomeworkSubmission $submission): Response
    {
        if ($user->hasPermission('homework.submit') && $this->scope->studentId($user) === $submission->student_id) {
            return Response::allow();
        }

        // Another student's work is not acknowledged to exist.
        return $user->hasPermission('homework.manage')
            ? $this->groups->runner($user, $submission->assignment->group, 'homework.manage')
            : Response::denyAsNotFound();
    }

    public function grade(User $user, HomeworkSubmission $submission): Response
    {
        return $this->groups->runner($user, $submission->assignment->group, 'homework.manage');
    }
}
