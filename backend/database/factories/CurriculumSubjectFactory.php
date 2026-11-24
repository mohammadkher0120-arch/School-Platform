<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\CurriculumSubject;
use App\Models\GradeLevel;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CurriculumSubject>
 */
class CurriculumSubjectFactory extends Factory
{
    protected $model = CurriculumSubject::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'grade_level_id' => GradeLevel::factory(),
            'subject_id' => Subject::factory(),
            'weekly_periods' => 5,
            'is_elective' => false,
        ];
    }
}
