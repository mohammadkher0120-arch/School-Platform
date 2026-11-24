<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WeeklyTimetableEntry extends Model
{
    use HasFactory;

    protected $table = 'public.weekly_timetable_entries';

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'academic_term_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(TeacherClassAssignment::class, 'teacher_class_assignment_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class, 'subject_id');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(SchoolPeriod::class, 'school_period_id');
    }

    public function attendanceSessions(): HasMany
    {
        return $this->hasMany(AttendanceSession::class, 'weekly_timetable_entry_id');
    }

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'term_start_date' => 'immutable_date',
            'term_end_date' => 'immutable_date',
        ];
    }
}
