<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ExamMode;
use Carbon\CarbonImmutable;
use Database\Factories\ExamFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $group_id
 * @property string $title
 * @property CarbonImmutable $exam_date
 * @property string $max_score
 * @property int $created_by
 * @property ExamMode $mode
 * @property string|null $instructions
 * @property CarbonImmutable|null $opens_at
 * @property CarbonImmutable|null $closes_at
 * @property int|null $duration_minutes
 * @property CarbonImmutable|null $results_published_at
 * @property bool $shuffle_questions
 * @property bool $shuffle_options
 */
class Exam extends Model
{
    /** @use HasFactory<ExamFactory> */
    use HasFactory;

    protected $fillable = ['title', 'exam_date', 'max_score', 'mode', 'instructions', 'opens_at', 'closes_at', 'duration_minutes', 'shuffle_questions', 'shuffle_options'];

    protected $attributes = ['mode' => 'offline', 'shuffle_questions' => false, 'shuffle_options' => false];

    protected function casts(): array
    {
        return [
            'exam_date' => 'immutable_date',
            'max_score' => 'decimal:2',
            'mode' => ExamMode::class,
            'opens_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'duration_minutes' => 'integer',
            'results_published_at' => 'immutable_datetime',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    public function marks(): HasMany
    {
        return $this->hasMany(ExamMark::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(ExamQuestion::class)->orderBy('position');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(ExamAttempt::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class)->orderBy('id');
    }

    public function isOnline(): bool
    {
        return $this->mode === ExamMode::Online;
    }

    public function resultsPublished(): bool
    {
        return $this->results_published_at !== null;
    }

    /** Whether a student may start or continue an attempt at this moment. */
    public function isOpenAt(CarbonImmutable $moment): bool
    {
        return $this->isOnline() && $this->opens_at !== null && $this->closes_at !== null
            && $moment->greaterThanOrEqualTo($this->opens_at) && $moment->lessThan($this->closes_at);
    }
}
