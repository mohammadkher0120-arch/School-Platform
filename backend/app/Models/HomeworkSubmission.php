<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\HomeworkSubmissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $assignment_id
 * @property int $student_id
 * @property string|null $body
 * @property CarbonImmutable $submitted_at
 * @property bool $is_late
 * @property string|null $score
 * @property string|null $feedback
 * @property int|null $graded_by
 * @property CarbonImmutable|null $graded_at
 */
class HomeworkSubmission extends Model
{
    /** @use HasFactory<HomeworkSubmissionFactory> */
    use HasFactory;

    protected $fillable = ['body'];

    protected function casts(): array
    {
        return [
            'submitted_at' => 'immutable_datetime',
            'graded_at' => 'immutable_datetime',
            'is_late' => 'boolean',
            'score' => 'decimal:2',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(HomeworkAssignment::class, 'assignment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function grader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'graded_by');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(Attachment::class, 'submission_id')->orderBy('id');
    }

    public function isGraded(): bool
    {
        return $this->graded_at !== null;
    }
}
