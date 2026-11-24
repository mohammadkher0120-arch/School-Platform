<?php

namespace Database\Factories;

use App\Models\EducationalStage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EducationalStage>
 */
class EducationalStageFactory extends Factory
{
    protected $model = EducationalStage::class;

    public function definition(): array
    {
        return [
            'code' => 'STG'.fake()->unique()->numerify('######'),
            'name_ar' => 'المرحلة '.fake()->unique()->numerify('####'),
            'display_order' => fake()->unique()->numberBetween(1, 30000),
            'is_active' => true,
        ];
    }
}
