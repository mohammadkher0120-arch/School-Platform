<?php

namespace Database\Factories;

use App\Models\AcademicTerm;
use App\Models\Assessment;
use App\Models\ClassSection;
use App\Models\CurriculumSubject;
use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Assessment>
 */
class AssessmentFactory extends Factory
{
    protected $model = Assessment::class;

    public function definition(): array
    {
        return [
            'class_section_id' => ClassSection::factory(),
            'academic_year_id' => fn (array $a): int => ClassSection::query()->whereKey($a['class_section_id'])->value('academic_year_id'),
            'grade_level_id' => fn (array $a): int => ClassSection::query()->whereKey($a['class_section_id'])->value('grade_level_id'),
            'academic_term_id' => fn (array $a): int => AcademicTerm::factory()->create(['academic_year_id' => $a['academic_year_id']])->getKey(),
            'subject_id' => function (array $a): int {
                $subject = Subject::factory()->create();
                CurriculumSubject::factory()->create(['academic_year_id' => $a['academic_year_id'], 'grade_level_id' => $a['grade_level_id'], 'subject_id' => $subject->getKey()]);

                return $subject->getKey();
            },
            'term_start_date' => fn (array $a): string => (string) AcademicTerm::query()->whereKey($a['academic_term_id'])->value('start_date'),
            'term_end_date' => fn (array $a): string => (string) AcademicTerm::query()->whereKey($a['academic_term_id'])->value('end_date'),
            'title' => 'اختبار '.fake()->unique()->numerify('####'),
            'scheduled_date' => fn (array $a): string => $a['term_start_date'],
            'maximum_score' => '100',
        ];
    }
}
