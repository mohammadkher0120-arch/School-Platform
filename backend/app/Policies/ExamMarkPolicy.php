<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ExamMark;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class ExamMarkPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function update(User $user, ExamMark $mark): Response
    {
        return $this->groups->manageExams($user, $mark->exam->group);
    }

    public function viewCorrections(User $user, ExamMark $mark): Response
    {
        if ($user->hasPermission('exams.view') && $this->scope->studentId($user) === $mark->student_id) {
            return Response::allow();
        }

        return $this->groups->runner($user, $mark->exam->group, 'exams.view');
    }
}
