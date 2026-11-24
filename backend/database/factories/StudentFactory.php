<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    protected $model = Student::class;

    public function definition(): array
    {
        return [
            'student_number' => 'STU'.fake()->unique()->numerify('######'),
            'name_ar' => fake('ar_SA')->name(),
            'name_en' => fake()->name(),
            'national_id' => 'SN'.fake()->unique()->numerify('##########'),
            'gender' => fake()->randomElement(['male', 'female']),
            'birth_date' => fake()->dateTimeBetween('-17 years', '-6 years')->format('Y-m-d'),
            'status' => 'active',
        ];
    }
}
