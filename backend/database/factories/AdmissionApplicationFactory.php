<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\AdmissionApplication;
use App\Models\GradeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdmissionApplication>
 */
class AdmissionApplicationFactory extends Factory
{
    protected $model = AdmissionApplication::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'student_name_ar' => fake('ar_SA')->name(),
            'guardian_name_ar' => fake('ar_SA')->name(),
            'gender' => fake()->randomElement(['male', 'female']),
            'status' => 'submitted',
        ];
    }
}
