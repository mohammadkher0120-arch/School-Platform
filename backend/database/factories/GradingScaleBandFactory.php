<?php

namespace Database\Factories;

use App\Models\GradingScale;
use App\Models\GradingScaleBand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradingScaleBand>
 */
class GradingScaleBandFactory extends Factory
{
    protected $model = GradingScaleBand::class;

    public function definition(): array
    {
        return [
            'grading_scale_id' => GradingScale::factory(),
            'label' => 'A',
            'min_percentage' => '0.00',
            'max_percentage' => '100.00',
        ];
    }
}
