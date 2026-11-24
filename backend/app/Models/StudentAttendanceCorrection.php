<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAttendanceCorrection extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $table = 'public.student_attendance_corrections';

    public function record(): BelongsTo
    {
        return $this->belongsTo(StudentAttendanceRecord::class, 'attendance_record_id');
    }

    public function corrector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'corrected_by_user_id');
    }

    protected function casts(): array
    {
        return [
        ];
    }
}
