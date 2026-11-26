<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class ExamPolicy
{
    public function __construct(private readonly GroupPolicy $groups) {}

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
}
