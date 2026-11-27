<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\BankQuestion;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Exams\QuestionBankService;
use Illuminate\Auth\Access\Response;

/**
 * The question bank is for the people who write exams. A question belongs to its course's bank: whoever may use that
 * bank sees it; only its author or the administration changes it.
 */
final class BankQuestionPolicy
{
    public function __construct(
        private readonly AccessScope $scope,
        private readonly QuestionBankService $bank,
    ) {}

    public function viewAny(User $user): Response
    {
        return $user->hasPermission('exams.manage') ? Response::allow() : Response::deny();
    }

    public function create(User $user): Response
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BankQuestion $question): Response
    {
        if (! $user->hasPermission('exams.manage')) {
            return Response::deny();
        }
        if (! $this->bank->canUseCourse($user, $question->course_id)) {
            return Response::denyAsNotFound();
        }

        return $question->created_by === $user->id || $this->scope->managesAllGroups($user)
            ? Response::allow()
            : Response::deny('Only the author or the administration changes a bank question.');
    }

    public function delete(User $user, BankQuestion $question): Response
    {
        return $this->update($user, $question);
    }
}
