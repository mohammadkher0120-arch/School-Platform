<?php

namespace Database\Factories;

use App\Models\AcademicYear;
use App\Models\ClassSection;
use App\Models\CurriculumSubject;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\TeacherClassAssignment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherClassAssignment>
 */
class TeacherClassAssignmentFactory extends Factory
{
    protected $model = TeacherClassAssignment::class;

    public function definition(): array
    {
        return [
            'class_section_id' => ClassSection::factory(),
            'academic_year_id' => fn (array $attributes): int => ClassSection::query()->whereKey($attributes['class_section_id'])->value('academic_year_id'),
            'grade_level_id' => fn (array $attributes): int => ClassSection::query()->whereKey($attributes['class_section_id'])->value('grade_level_id'),
            // The subject must be in the curriculum of the grade for the year.
            'subject_id' => function (array $attributes): int {
                $subject = Subject::factory()->create();
                CurriculumSubject::factory()->create([
                    'academic_year_id' => $attributes['academic_year_id'], 'grade_level_id' => $attributes['grade_level_id'], 'subject_id' => $subject->getKey(),
                ]);

                return $subject->getKey();
            },
            'teacher_id' => Teacher::factory(),
            'start_date' => fn (array $attributes): string => (string) AcademicYear::query()->whereKey($attributes['academic_year_id'])->value('start_date'),
        ];
    }
}
