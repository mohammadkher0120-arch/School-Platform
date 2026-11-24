<?php

namespace Database\Factories;

use App\Models\StudentAttendanceCorrection;
use App\Models\StudentAttendanceRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentAttendanceCorrection>
 */
class StudentAttendanceCorrectionFactory extends Factory
{
    protected $model = StudentAttendanceCorrection::class;

    public function definition(): array
    {
        return [
            'attendance_record_id' => StudentAttendanceRecord::factory(),
            'previous_status' => 'present',
            'new_status' => 'absent',
            'corrected_by_user_id' => User::factory(),
        ];
    }
}
