<?php

namespace Database\Factories;

use App\Models\Assessment;
use App\Models\StudentEnrollment;
use App\Models\StudentMark;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentMark>
 */
class StudentMarkFactory extends Factory
{
    protected $model = StudentMark::class;

    public function definition(): array
    {
        return [
            'assessment_id' => Assessment::factory(),
            'academic_year_id' => fn (array $a): int => Assessment::query()->whereKey($a['assessment_id'])->value('academic_year_id'),
            'academic_term_id' => fn (array $a): int => Assessment::query()->whereKey($a['assessment_id'])->value('academic_term_id'),
            'class_section_id' => fn (array $a): int => Assessment::query()->whereKey($a['assessment_id'])->value('class_section_id'),
            'grade_level_id' => fn (array $a): int => Assessment::query()->whereKey($a['assessment_id'])->value('grade_level_id'),
            'subject_id' => fn (array $a): int => Assessment::query()->whereKey($a['assessment_id'])->value('subject_id'),
            'scheduled_date' => fn (array $a): string => (string) Assessment::query()->whereKey($a['assessment_id'])->value('scheduled_date'),
            'maximum_score' => fn (array $a): string => (string) Assessment::query()->whereKey($a['assessment_id'])->value('maximum_score'),
            'student_enrollment_id' => fn (array $a): int => StudentEnrollment::factory()->create([
                'class_section_id' => $a['class_section_id'], 'academic_year_id' => $a['academic_year_id'], 'grade_level_id' => $a['grade_level_id'],
            ])->getKey(),
            'student_id' => fn (array $a): int => StudentEnrollment::query()->whereKey($a['student_enrollment_id'])->value('student_id'),
            'status' => 'graded',
            'score' => '80',
            'recorded_by_user_id' => User::factory(),
        ];
    }

    public function absent(): static
    {
        return $this->state(['status' => 'absent', 'score' => null]);
    }
}
