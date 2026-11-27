<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An announcement to the whole institute (group_id null) or to one group.
 *
 * @property int $id
 * @property int|null $group_id
 * @property string $title
 * @property string $body
 * @property bool $is_pinned
 * @property int $created_by
 */
class Announcement extends Model
{
    protected $fillable = ['group_id', 'title', 'body', 'is_pinned'];

    protected $attributes = ['is_pinned' => false];

    protected function casts(): array
    {
        return ['is_pinned' => 'boolean'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
