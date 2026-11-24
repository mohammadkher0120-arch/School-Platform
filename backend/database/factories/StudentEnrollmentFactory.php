<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\Student;
use App\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentEnrollment>
 */
class StudentEnrollmentFactory extends Factory
{
    protected $model = StudentEnrollment::class;

    public function definition(): array
    {
        return [
            'class_section_id' => ClassSection::factory(),
            'academic_year_id' => fn (array $attributes): int => ClassSection::query()->whereKey($attributes['class_section_id'])->value('academic_year_id'),
            'grade_level_id' => fn (array $attributes): int => ClassSection::query()->whereKey($attributes['class_section_id'])->value('grade_level_id'),
            'student_id' => Student::factory(),
            'enrollment_date' => fn (array $attributes): string => (string) AcademicYear::query()->whereKey($attributes['academic_year_id'])->value('start_date'),
            'enrollment_type' => 'regular',
            'status' => 'active',
        ];
    }
}
