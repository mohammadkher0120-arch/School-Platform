<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentMark extends Model
{
    use HasFactory;

    protected $table = 'public.student_marks';

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(Assessment::class, 'assessment_id');
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function corrections(): HasMany
    {
        return $this->hasMany(StudentMarkCorrection::class, 'student_mark_id');
    }

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'immutable_date',
            'maximum_score' => 'decimal:4',
            'score' => 'decimal:4',
        ];
    }
}
