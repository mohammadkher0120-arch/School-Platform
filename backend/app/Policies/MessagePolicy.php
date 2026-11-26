<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ConversationType;
use App\Models\Message;
use App\Models\User;
use App\Services\Access\AccessScope;
use Illuminate\Auth\Access\Response;

final class MessagePolicy
{
    public function __construct(
        private readonly ConversationPolicy $conversations,
        private readonly AccessScope $scope,
    ) {}

    /**
     * The sender removes their own message; moderators and the group's teacher remove any message in the room.
     */
    public function delete(User $user, Message $message): Response
    {
        $conversation = $message->conversation;
        $access = $this->conversations->view($user, $conversation);
        if ($access->denied()) {
            return $access;
        }
        $teachesRoom = $conversation->type === ConversationType::Group
            && $this->scope->teachesGroup($user, $conversation->group);

        return $message->sender_id === $user->id || $user->hasPermission('chat.moderate') || $teachesRoom
            ? Response::allow()
            : Response::deny('Only the sender, the group teacher or the administration can remove this message.');
    }
}
