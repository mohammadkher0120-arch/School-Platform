<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Services\Chat\InboxEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property InboxEntry $resource
 */
final class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource;
        $conversation = $entry->conversation;

        return [
            'id' => $conversation->id,
            'type' => $conversation->type->value,
            'group_id' => $conversation->group_id,
            'title' => $entry->title,
            'counterpart' => $entry->counterpart === null ? null : ['id' => $entry->counterpart->id, 'name' => $entry->counterpart->name],
            'last_message' => $entry->lastMessage === null ? null : (new MessageResource($entry->lastMessage))->resolve($request),
            'unread_count' => $entry->unreadCount,
            'updated_at' => $conversation->updated_at?->toIso8601String(),
        ];
    }
}
