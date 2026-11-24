<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\AcademicYear;
use App\Models\AssessmentType;
use App\Models\AssessmentWeight;
use App\Models\CurriculumSubject;
use App\Models\GradeLevel;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentWeight>
 */
class AssessmentWeightFactory extends Factory
{
    protected $model = AssessmentWeight::class;

    public function definition(): array
    {
        return [
            'academic_year_id' => AcademicYear::factory(),
            'academic_term_id' => fn (array $attributes): int => AcademicTerm::factory()->create(['academic_year_id' => $attributes['academic_year_id']])->getKey(),
            'grade_level_id' => GradeLevel::factory(),
            // The subject must be in the curriculum of the grade for the year.
            'subject_id' => function (array $attributes): int {
                $subject = Subject::factory()->create();
                CurriculumSubject::factory()->create([
                    'academic_year_id' => $attributes['academic_year_id'], 'grade_level_id' => $attributes['grade_level_id'], 'subject_id' => $subject->getKey(),
                ]);

                return $subject->getKey();
            },
            'assessment_type_id' => AssessmentType::factory(),
            'weight' => '100.00',
        ];
    }
}
