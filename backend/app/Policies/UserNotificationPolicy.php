<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Auth\Access\Response;

final class UserNotificationPolicy
{
    public function update(User $user, UserNotification $notification): Response
    {
        return $notification->user_id === $user->id ? Response::allow() : Response::denyAsNotFound();
    }
}
