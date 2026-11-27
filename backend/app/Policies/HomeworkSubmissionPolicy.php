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

    public function grade(User $user, HomeworkSubmission $submission): Response
    {
        return $this->groups->runner($user, $submission->assignment->group, 'homework.manage');
    }
}
