<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Course;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Course>
 */
final class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        return [
            'code' => 'C-'.Str::upper(Str::random(8)),
            'name' => fake()->randomElement(['English B1', 'Python Basics', 'Algebra', 'Graphic Design', 'Physics']).' '.fake()->numberBetween(1, 999),
            'description' => fake()->sentence(),
            'default_price' => '150.00',
            'duration_hours' => 30,
            'is_active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(['is_active' => false]);
    }
}
