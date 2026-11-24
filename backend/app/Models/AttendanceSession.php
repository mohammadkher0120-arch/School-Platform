<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'public.attendance_sessions';

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(WeeklyTimetableEntry::class, 'weekly_timetable_entry_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'teacher_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function records(): HasMany
    {
        return $this->hasMany(StudentAttendanceRecord::class, 'attendance_session_id');
    }

    protected function casts(): array
    {
        return [
            'attendance_date' => 'immutable_date',
        ];
    }
}
