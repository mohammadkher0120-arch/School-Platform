<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name_ar', 'name_en', 'capacity', 'room_number', 'room_id', 'gender', 'is_active'])]
class ClassSection extends Model
{
    use HasFactory;

    protected $table = 'public.class_sections';

    public function year(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(GradeLevel::class, 'grade_level_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'class_section_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherClassAssignment::class, 'class_section_id');
    }

    public function timetableEntries(): HasMany
    {
        return $this->hasMany(WeeklyTimetableEntry::class, 'class_section_id');
    }

    protected function casts(): array
    {
        return [
            'academic_year_id' => 'integer',
            'grade_level_id' => 'integer',
            'capacity' => 'integer',
            'room_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
