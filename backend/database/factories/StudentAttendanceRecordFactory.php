<?php

namespace Database\Factories;

use App\Models\AttendanceSession;
use App\Models\ClassSection;
use App\Models\StudentAttendanceRecord;
use App\Models\StudentEnrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAttendanceRecord>
 */
class StudentAttendanceRecordFactory extends Factory
{
    protected $model = StudentAttendanceRecord::class;

    public function definition(): array
    {
        return [
            'attendance_session_id' => AttendanceSession::factory(),
            'academic_year_id' => fn (array $a): int => AttendanceSession::query()->whereKey($a['attendance_session_id'])->value('academic_year_id'),
            'class_section_id' => fn (array $a): int => AttendanceSession::query()->whereKey($a['attendance_session_id'])->value('class_section_id'),
            'student_enrollment_id' => fn (array $a): int => StudentEnrollment::factory()->create([
                'class_section_id' => $a['class_section_id'], 'academic_year_id' => $a['academic_year_id'],
                'grade_level_id' => ClassSection::query()->whereKey($a['class_section_id'])->value('grade_level_id'),
            ])->getKey(),
            'student_id' => fn (array $a): int => StudentEnrollment::query()->whereKey($a['student_enrollment_id'])->value('student_id'),
            'status' => 'present',
            'recorded_by_user_id' => User::factory(),
        ];
    }
}
