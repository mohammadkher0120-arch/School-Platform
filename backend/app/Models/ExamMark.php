<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property string|null $score
 * @property bool $is_absent
 * @property string|null $note
 */
class ExamMark extends Model
{
    protected $fillable = ['exam_id', 'student_id', 'score', 'is_absent', 'note'];

    protected function casts(): array
    {
        return [
            'score' => 'decimal:2',
            'is_absent' => 'boolean',
        ];
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(ExamMarkCorrection::class);
    }
}
