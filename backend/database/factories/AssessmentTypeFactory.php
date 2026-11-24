<?php

namespace Database\Factories;

use App\Models\AssessmentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AssessmentType>
 */
class AssessmentTypeFactory extends Factory
{
    protected $model = AssessmentType::class;

    public function definition(): array
    {
        return [
            'code' => 'AST'.fake()->unique()->numerify('######'),
            'name_ar' => 'نوع '.fake()->unique()->numerify('####'),
            'is_active' => true,
        ];
    }
}
