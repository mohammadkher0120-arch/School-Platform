<?php

namespace Database\Factories;

use App\Models\GradingScale;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradingScale>
 */
class GradingScaleFactory extends Factory
{
    protected $model = GradingScale::class;

    public function definition(): array
    {
        return [
            'code' => 'GSC'.fake()->unique()->numerify('######'),
            'name_ar' => 'سلم '.fake()->unique()->numerify('####'),
            'pass_percentage' => '50.00',
            'is_default' => false,
            'is_active' => true,
        ];
    }
}
