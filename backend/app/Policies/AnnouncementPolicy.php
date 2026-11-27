<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Announcement;
use App\Models\User;
use App\Services\Access\AccessScope;
use App\Services\Announcements\AnnouncementService;
use Illuminate\Auth\Access\Response;

/**
 * Everyone signed in reads announcements (the list is scoped). Publishing needs announcements.publish; changing one
 * is for its author or the administration, among those who may see it.
 */
final class AnnouncementPolicy
{
    public function __construct(
        private readonly AccessScope $scope,
        private readonly AnnouncementService $announcements,
    ) {}

    public function viewAny(User $user): Response
    {
        return Response::allow();
    }

    public function create(User $user): Response
    {
        return $user->hasPermission('announcements.publish') ? Response::allow() : Response::deny();
    }

    public function update(User $user, Announcement $announcement): Response
    {
        $visible = $announcement->group_id === null || $this->scope->visibleGroups($user)->whereKey($announcement->group_id)->exists();
        if (! $visible) {
            return Response::denyAsNotFound();
        }
        if (! $user->hasPermission('announcements.publish')) {
            return Response::deny();
        }

        return $this->announcements->canManage($user, $announcement) ? Response::allow() : Response::deny('Only the author or the administration changes an announcement.');
    }

    public function delete(User $user, Announcement $announcement): Response
    {
        return $this->update($user, $announcement);
    }
}
