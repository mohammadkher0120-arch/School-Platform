<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Student>
 */
final class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'student_number' => 'S-'.Str::upper(Str::random(10)),
            'full_name' => fake()->name(),
            'phone' => fake()->numerify('+9627########'),
            'guardian_name' => fake()->name(),
            'guardian_phone' => fake()->numerify('+9627########'),
            'status' => 'active',
        ];
    }

    public function withStatus(string $status): self
    {
        return $this->state(['status' => $status]);
    }
}
