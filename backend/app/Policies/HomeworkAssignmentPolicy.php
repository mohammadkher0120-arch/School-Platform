<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HomeworkAssignment;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class HomeworkAssignmentPolicy
{
    public function __construct(
        private readonly GroupPolicy $groups,
        private readonly AccessScope $scope,
    ) {}

    public function view(User $user, HomeworkAssignment $assignment): Response
    {
        return $this->groups->viewHomework($user, $assignment->group);
    }

    public function update(User $user, HomeworkAssignment $assignment): Response
    {
        return $this->groups->manageHomework($user, $assignment->group);
    }

    public function delete(User $user, HomeworkAssignment $assignment): Response
    {
        return $this->groups->manageHomework($user, $assignment->group);
    }

    /** Add files to the homework, and publish its results. */
    public function manage(User $user, HomeworkAssignment $assignment): Response
    {
        return $this->groups->manageHomework($user, $assignment->group);
    }

    public function viewSubmissions(User $user, HomeworkAssignment $assignment): Response
    {
        return $this->groups->manageHomework($user, $assignment->group);
    }

    /**
     * A student reads their own submission in any group they attend or completed.
     */
    public function viewOwnSubmission(User $user, HomeworkAssignment $assignment): Response
    {
        if (! $user->hasPermission('homework.submit') || $this->scope->studentId($user) === null) {
            return Response::deny();
        }

        return $this->groups->member($user, $assignment->group, 'homework.view');
    }

    /**
     * Handing in work needs an active enrollment: a student who completed the group can read but not submit.
     */
    public function submit(User $user, HomeworkAssignment $assignment): Response
    {
        $access = $this->viewOwnSubmission($user, $assignment);
        if ($access->denied()) {
            return $access;
        }

        return $this->scope->activelyAttends($user, $assignment->group)
            ? Response::allow()
            : Response::deny('Only students actively enrolled in the group can hand in homework.');
    }

    /** The student's list of their own homework across groups. */
    public function viewOwnList(User $user): Response
    {
        return $user->hasPermission('homework.submit') ? Response::allow() : Response::deny();
    }

    /** The grading queue of the groups the account runs. */
    public function viewGradingQueue(User $user): Response
    {
        return $user->hasPermission('homework.manage') ? Response::allow() : Response::deny();
    }
}
