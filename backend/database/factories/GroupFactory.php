<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Course;
use App\Models\Group;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Group>
 */
final class GroupFactory extends Factory
{
    protected $model = Group::class;

    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'teacher_id' => Teacher::factory(),
            'name' => 'Group '.fake()->unique()->numberBetween(1, 1_000_000),
            'capacity' => 20,
            'start_date' => now()->subWeek()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
            'schedule_days' => ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'start_time' => '17:00',
            'end_time' => '19:00',
            'room_name' => 'Room '.fake()->numberBetween(1, 20),
            'status' => 'active',
        ];
    }

    public function forTeacher(Teacher $teacher): self
    {
        return $this->state(['teacher_id' => $teacher->id]);
    }

    public function withStatus(string $status): self
    {
        return $this->state(['status' => $status]);
    }
}
