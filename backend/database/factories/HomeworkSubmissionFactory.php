<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\HomeworkAssignment;
use App\Models\HomeworkSubmission;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomeworkSubmission>
 */
final class HomeworkSubmissionFactory extends Factory
{
    protected $model = HomeworkSubmission::class;

    public function definition(): array
    {
        return [
            'assignment_id' => HomeworkAssignment::factory(),
            'student_id' => Student::factory(),
            'body' => fake()->paragraph(),
            'submitted_at' => now(),
            'is_late' => false,
        ];
    }
}
