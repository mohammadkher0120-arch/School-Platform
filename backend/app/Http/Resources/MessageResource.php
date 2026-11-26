<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A removed message keeps its place in the history but no longer shows its text.
 *
 * @mixin Message
 */
final class MessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender' => $this->whenLoaded('sender', fn (): array => ['id' => $this->sender->id, 'name' => $this->sender->name]),
            'body' => $this->deleted_at === null ? $this->body : null,
            'is_deleted' => $this->deleted_at !== null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
