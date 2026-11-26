<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
final class EnrollmentFactory extends Factory
{
    protected $model = Enrollment::class;

    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'group_id' => Group::factory(),
            'agreed_price' => '150.00',
            'status' => 'active',
            'enrolled_at' => now()->subWeek()->toDateString(),
        ];
    }

    public function withdrawn(): self
    {
        return $this->state(['status' => 'withdrawn', 'withdrawn_at' => now()->toDateString()]);
    }

    public function completed(): self
    {
        return $this->state(['status' => 'completed']);
    }
}
