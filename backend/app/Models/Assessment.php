<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'scheduled_date', 'maximum_score', 'category'])]
class Assessment extends Model
{
    use HasFactory;

    protected $table = 'public.assessments';

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function marks(): HasMany
    {
        return $this->hasMany(StudentMark::class, 'assessment_id');
    }

    protected function casts(): array
    {
        return [
            'academic_term_id' => 'integer',
            'class_section_id' => 'integer',
            'subject_id' => 'integer',
            'curriculum_is_elective' => 'boolean',
            'scheduled_date' => 'immutable_date',
            'maximum_score' => 'decimal:4',
            'assessment_type_id' => 'integer',
        ];
    }
}
