<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A chat message. Deleting only stamps deleted_at: the text stays for moderation but is never returned again.
 *
 * @property int $id
 * @property int $conversation_id
 * @property int $sender_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $deleted_at
 */
class Message extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['conversation_id', 'sender_id', 'body'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'deleted_at' => 'immutable_datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }
}
