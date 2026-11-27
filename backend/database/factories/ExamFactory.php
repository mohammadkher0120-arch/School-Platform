<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Exam;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Exam>
 */
final class ExamFactory extends Factory
{
    protected $model = Exam::class;

    public function definition(): array
    {
        return [
            'group_id' => Group::factory(),
            'title' => 'Quiz '.fake()->numberBetween(1, 20),
            'exam_date' => now()->toDateString(),
            'max_score' => '20.00',
            'created_by' => User::factory(),
        ];
    }

    /** An online exam open from an hour ago for a day, 30 minutes long. */
    public function online(): self
    {
        return $this->state(fn (): array => [
            'mode' => 'online',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addDay(),
            'duration_minutes' => 30,
        ]);
    }
}
