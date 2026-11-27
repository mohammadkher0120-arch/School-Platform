<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $question_id
 * @property int $position
 * @property string $body
 * @property bool $is_correct
 */
class ExamQuestionOption extends Model
{
    public $timestamps = false;

    protected $fillable = ['question_id', 'position', 'body', 'is_correct'];

    protected function casts(): array
    {
        return [
            'is_correct' => 'boolean',
            'position' => 'integer',
        ];
    }
}
