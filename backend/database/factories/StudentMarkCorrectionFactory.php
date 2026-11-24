<?php

namespace Database\Factories;

use App\Models\StudentMark;
use App\Models\StudentMarkCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentMarkCorrection>
 */
class StudentMarkCorrectionFactory extends Factory
{
    protected $model = StudentMarkCorrection::class;

    public function definition(): array
    {
        return [
            'student_mark_id' => StudentMark::factory(),
            'previous_status' => 'graded',
            'previous_score' => '80',
            'new_status' => 'graded',
            'new_score' => '90',
            'reason' => 'Corrected after a review of the paper',
            'corrected_by_user_id' => User::factory(),
        ];
    }
}
