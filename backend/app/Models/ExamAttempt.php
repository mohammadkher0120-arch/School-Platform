<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One student's sitting of an online exam. It is open until `submitted_at` is set, which happens when the student
 * hands it in or, at the latest, at `deadline_at`.
 *
 * @property int $id
 * @property int $exam_id
 * @property int $student_id
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $deadline_at
 * @property CarbonImmutable|null $submitted_at
 * @property string|null $auto_score
 * @property string|null $score
 * @property string|null $feedback
 * @property int|null $graded_by
 * @property CarbonImmutable|null $graded_at
 * @property int|null $shuffle_seed the seed of this student's question and option order, when the exam shuffles
 */
class ExamAttempt extends Model
{
    protected $fillable = ['exam_id', 'student_id', 'started_at', 'deadline_at', 'shuffle_seed'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'submitted_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
            'auto_score' => 'decimal:2',
            'score' => 'decimal:2',
            'shuffle_seed' => 'integer',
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

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function answers(): HasMany
    {
        return $this->hasMany(ExamAnswer::class, 'attempt_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'attempt_id')->orderBy('id');
    }

    public function isSubmitted(): bool
    {
        return $this->submitted_at !== null;
    }

    public function isGraded(): bool
    {
        return $this->graded_at !== null;
    }

    /** in_progress, submitted (waiting for the teacher) or graded. */
    public function status(): string
    {
        return match (true) {
            $this->isGraded() => 'graded',
            $this->isSubmitted() => 'submitted',
            default => 'in_progress',
        };
    }
}
