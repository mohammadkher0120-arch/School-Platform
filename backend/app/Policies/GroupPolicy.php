<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Group;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

/**
 * Access to a group and to everything inside it. A missing permission answers 403; a group outside the account's
 * scope answers 404, so its existence is not revealed.
 */
final class GroupPolicy
{
    public function __construct(private readonly AccessScope $scope) {}

    public function viewAny(User $user): Response
    {
        return $this->permit($user, 'groups.view');
    }

    public function view(User $user, Group $group): Response
    {
        return $this->member($user, $group, 'groups.view');
    }

    public function create(User $user): Response
    {
        return $this->permit($user, 'groups.manage');
    }

    public function update(User $user, Group $group): Response
    {
        return $this->permit($user, 'groups.manage');
    }

    public function delete(User $user, Group $group): Response
    {
        return $this->permit($user, 'groups.manage');
    }

    /** The roster of the group: its administrator or its own teacher. */
    public function viewEnrollments(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'students.view');
    }

    public function enroll(User $user, Group $group): Response
    {
        return $this->permit($user, 'enrollments.manage');
    }

    /**
     * The account holds the permission and runs the group (administrator or the group's teacher).
     */
    public function runner(User $user, Group $group, string $permission): Response
    {
        if (! $user->hasPermission($permission)) {
            return Response::deny();
        }

        return $this->scope->canRunGroup($user, $group) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * The account holds the permission and may open the group (administrator, its teacher or an enrolled student).
     */
    public function member(User $user, Group $group, string $permission): Response
    {
        if (! $user->hasPermission($permission)) {
            return Response::deny();
        }

        return $this->scope->canSeeGroup($user, $group) ? Response::allow() : Response::denyAsNotFound();
    }

    private function permit(User $user, string $permission): Response
    {
        return $user->hasPermission($permission) ? Response::allow() : Response::deny();
    }
}
