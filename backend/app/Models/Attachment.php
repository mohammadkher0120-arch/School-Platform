<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stored file of a homework, a submission, an exam paper or an exam attempt (exactly one of the four owners).
 *
 * @property int $id
 * @property int|null $assignment_id
 * @property int|null $submission_id
 * @property int|null $exam_id
 * @property int|null $attempt_id
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property int|null $uploaded_by
 * @property CarbonImmutable $created_at
 */
class Attachment extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['assignment_id', 'submission_id', 'exam_id', 'attempt_id', 'path', 'original_name', 'mime_type', 'size_bytes', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(HomeworkAssignment::class, 'assignment_id');
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(HomeworkSubmission::class, 'submission_id');
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(ExamAttempt::class, 'attempt_id');
    }

    /** The group the file belongs to, through whichever record owns it. */
    public function group(): Group
    {
        return match (true) {
            $this->assignment_id !== null => $this->assignment->group,
            $this->submission_id !== null => $this->submission->assignment->group,
            $this->exam_id !== null => $this->exam->group,
            default => $this->attempt->exam->group,
        };
    }
}
