<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MaterialType;
use Carbon\CarbonImmutable;
use Database\Factories\GroupMaterialFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $group_id
 * @property int $uploaded_by
 * @property string $title
 * @property string|null $description
 * @property MaterialType $type
 * @property string|null $file_path
 * @property string|null $external_url
 * @property string|null $mime_type
 * @property int|null $file_size
 * @property int $sort_order
 * @property CarbonImmutable $published_at
 */
class GroupMaterial extends Model
{
    /** @use HasFactory<GroupMaterialFactory> */
    use HasFactory;

    protected $fillable = ['title', 'description', 'external_url', 'sort_order', 'published_at'];

    protected function casts(): array
    {
        return [
            'type' => MaterialType::class,
            'file_size' => 'integer',
            'sort_order' => 'integer',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isPublished(): bool
    {
        return ! $this->published_at->isFuture();
    }
}
