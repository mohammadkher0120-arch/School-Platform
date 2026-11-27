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

    public function viewMaterials(User $user, Group $group): Response
    {
        return $this->member($user, $group, 'materials.view');
    }

    public function manageMaterials(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'materials.manage');
    }

    public function viewHomework(User $user, Group $group): Response
    {
        return $this->member($user, $group, 'homework.view');
    }

    public function manageHomework(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'homework.manage');
    }

    public function viewSessions(User $user, Group $group): Response
    {
        return $this->member($user, $group, 'attendance.view');
    }

    public function manageAttendance(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'attendance.manage');
    }

    public function viewExams(User $user, Group $group): Response
    {
        return $this->member($user, $group, 'exams.view');
    }

    /** The group's attendance and grade spreadsheets: whoever runs the group. */
    public function viewReports(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'students.view');
    }

    public function manageExams(User $user, Group $group): Response
    {
        return $this->runner($user, $group, 'exams.manage');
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
