<?php

namespace Database\Factories;

use App\Models\EducationalStage;
use App\Models\GradeLevel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradeLevel>
 */
class GradeLevelFactory extends Factory
{
    protected $model = GradeLevel::class;

    public function definition(): array
    {
        return [
            'educational_stage_id' => EducationalStage::factory(),
            'code' => 'GRD'.fake()->unique()->numerify('######'),
            'name_ar' => 'الصف '.fake()->unique()->numerify('####'),
            'level_order' => fake()->unique()->numberBetween(1, 30000),
            'is_active' => true,
        ];
    }
}
