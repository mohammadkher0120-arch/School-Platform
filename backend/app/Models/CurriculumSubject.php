<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['weekly_periods', 'is_elective'])]
class CurriculumSubject extends Model
{
    use HasFactory;

    protected $table = 'public.curriculum_subjects';

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'grade_level_id' => 'integer',
            'subject_id' => 'integer',
            'weekly_periods' => 'integer',
            'is_elective' => 'boolean',
        ];
    }
}
