<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\GroupSession;
use App\Models\User;
use Illuminate\Auth\Access\Response;

final class GroupSessionPolicy
{
    public function __construct(private readonly GroupPolicy $groups) {}

    /** Members open a session; a student sees only their own record in it. */
    public function view(User $user, GroupSession $session): Response
    {
        return $this->groups->viewSessions($user, $session->group);
    }

    public function record(User $user, GroupSession $session): Response
    {
        return $this->groups->manageAttendance($user, $session->group);
    }
}
