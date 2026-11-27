<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QuestionKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A reusable question of a course's question bank. Copied into an exam, never referenced by it.
 *
 * @property int $id
 * @property int $course_id
 * @property int $created_by
 * @property QuestionKind $kind
 * @property string $body
 * @property string $points
 * @property list<array{body: string, is_correct: bool}> $options
 */
class BankQuestion extends Model
{
    protected $fillable = ['course_id', 'kind', 'body', 'points', 'options'];

    protected $attributes = ['options' => '[]'];

    protected function casts(): array
    {
        return [
            'kind' => QuestionKind::class,
            'points' => 'decimal:2',
            'options' => 'array',
        ];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
