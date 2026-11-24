<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['end_date', 'is_active'])]
class TeacherClassAssignment extends Model
{
    use HasFactory;

    public const ROLES = ['lead', 'co_teacher', 'assistant', 'substitute'];

    protected $table = 'public.teacher_class_assignments';

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(WeeklyTimetableEntry::class, 'teacher_class_assignment_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'grade_level_id' => 'integer',
            'class_section_id' => 'integer',
            'subject_id' => 'integer',
            'teacher_id' => 'integer',
            'academic_term_id' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_active' => 'boolean',
        ];
    }
}
