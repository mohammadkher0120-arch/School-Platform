<?php

namespace Database\Factories;

use App\Models\Teacher;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Teacher>
 */
class TeacherFactory extends Factory
{
    protected $model = Teacher::class;

    public function definition(): array
    {
        return [
            'employee_number' => 'TCH'.fake()->unique()->numerify('######'),
            'name_ar' => fake('ar_SA')->name(),
            'name_en' => fake()->name(),
            'national_id' => 'TN'.fake()->unique()->numerify('##########'),
            'gender' => fake()->randomElement(['male', 'female']),
            'is_active' => true,
        ];
    }
}
