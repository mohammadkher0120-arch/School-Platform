<?php

declare(strict_types=1);

namespace App\Services\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

/**
 * One line of a user's inbox.
 */
final readonly class InboxEntry
{
    public function __construct(
        public Conversation $conversation,
        public string $title,
        public ?User $counterpart,
        public ?Message $lastMessage,
        public int $unreadCount,
    ) {}
}
