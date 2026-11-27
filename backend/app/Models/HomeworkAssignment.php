<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HomeworkAssignmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $group_id
 * @property int $created_by
 * @property string $title
 * @property string $description
 * @property CarbonImmutable $due_at
 * @property string|null $max_score
 * @property bool $allow_late
 * @property CarbonImmutable|null $results_published_at
 */
class HomeworkAssignment extends Model
{
    /** @use HasFactory<HomeworkAssignmentFactory> */
    use HasFactory;

    protected $fillable = ['title', 'description', 'due_at', 'max_score', 'allow_late'];

    protected $attributes = ['allow_late' => false];

    protected function casts(): array
    {
        return [
            'due_at' => 'immutable_datetime',
            'max_score' => 'decimal:2',
            'allow_late' => 'boolean',
            'results_published_at' => 'immutable_datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(HomeworkSubmission::class, 'assignment_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'assignment_id')->orderBy('id');
    }

    public function resultsPublished(): bool
    {
        return $this->results_published_at !== null;
    }

    public function acceptsSubmissionsAt(CarbonImmutable $moment): bool
    {
        return $this->allow_late || $moment->lessThanOrEqualTo($this->due_at);
    }
}
