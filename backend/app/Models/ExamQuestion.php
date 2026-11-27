<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuestionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $position
 * @property QuestionKind $kind
 * @property string $body
 * @property string $points
 */
class ExamQuestion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['exam_id', 'position', 'kind', 'body', 'points'];

    protected function casts(): array
    {
        return [
            'kind' => QuestionKind::class,
            'points' => 'decimal:2',
            'position' => 'integer',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(ExamQuestionOption::class, 'question_id')->orderBy('position');
    }

    /**
     * @return list<int> the ids of the correct options, ascending
     */
    public function correctOptionIds(): array
    {
        $ids = $this->options->where('is_correct', true)->pluck('id')->map(static fn ($id): int => (int) $id)->all();
        sort($ids);

        return array_values($ids);
    }
}
