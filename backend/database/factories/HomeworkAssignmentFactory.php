<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use App\Models\HomeworkAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HomeworkAssignment>
 */
final class HomeworkAssignmentFactory extends Factory
{
    protected $model = HomeworkAssignment::class;

    public function definition(): array
    {
        return [
            'group_id' => Group::factory(),
            'created_by' => User::factory(),
            'title' => 'Exercise set '.fake()->numberBetween(1, 30),
            'description' => fake()->paragraph(),
            'due_at' => now()->addWeek(),
            'max_score' => '10.00',
            'allow_late' => false,
        ];
    }

    public function overdue(bool $allowLate = false): self
    {
        return $this->state(['due_at' => now()->subDay(), 'allow_late' => $allowLate]);
    }
}
