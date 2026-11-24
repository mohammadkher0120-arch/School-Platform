<?php

namespace Database\Factories;

use App\Models\FeeCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeeCategory>
 */
class FeeCategoryFactory extends Factory
{
    protected $model = FeeCategory::class;

    public function definition(): array
    {
        return [
            'code' => 'FEE'.fake()->unique()->numerify('######'),
            'name_ar' => 'رسوم '.fake()->unique()->numerify('####'),
            'is_active' => true,
        ];
    }
}
