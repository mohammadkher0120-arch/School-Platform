<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ConversationType;
use App\Models\Conversation;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Auth\Access\Response;

final class ConversationPolicy
{
    public function __construct(private readonly ChatService $chat) {}

    public function viewAny(User $user): Response
    {
        return $user->hasPermission('chat.use') ? Response::allow() : Response::deny();
    }

    public function createDirect(User $user): Response
    {
        return $this->viewAny($user);
    }

    /**
     * Participants read and write; moderators also reach every group room. Others are not told it exists.
     */
    public function view(User $user, Conversation $conversation): Response
    {
        if (! $user->hasPermission('chat.use')) {
            return Response::deny();
        }
        if ($this->chat->isParticipant($conversation, $user)
            || ($conversation->type === ConversationType::Group && $user->hasPermission('chat.moderate'))) {
            return Response::allow();
        }

        return Response::denyAsNotFound();
    }
}
