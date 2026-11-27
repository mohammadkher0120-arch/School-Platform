<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attempt_id
 * @property int $question_id
 * @property list<int> $selected_option_ids
 * @property string|null $text_answer
 * @property string|null $points
 * @property string|null $feedback
 */
class ExamAnswer extends Model
{
    protected $fillable = ['attempt_id', 'question_id', 'selected_option_ids', 'text_answer'];

    protected $attributes = ['selected_option_ids' => '[]'];

    protected function casts(): array
    {
        return [
            'selected_option_ids' => 'array',
            'points' => 'decimal:2',
        ];
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(ExamQuestion::class, 'question_id');
    }
}
