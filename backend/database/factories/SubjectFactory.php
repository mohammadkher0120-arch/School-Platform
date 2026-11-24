<?php

namespace Database\Factories;

use App\Models\Subject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subject>
 */
class SubjectFactory extends Factory
{
    protected $model = Subject::class;

    public function definition(): array
    {
        return [
            'code' => 'SUB'.fake()->unique()->numerify('######'),
            'name_ar' => 'مادة '.fake()->unique()->numerify('####'),
            'name_en' => fake()->unique()->words(2, true),
            'is_active' => true,
        ];
    }
}
