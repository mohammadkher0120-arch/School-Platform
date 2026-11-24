<?php

namespace Database\Factories;

use App\Models\StaffPosition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffPosition>
 */
class StaffPositionFactory extends Factory
{
    protected $model = StaffPosition::class;

    public function definition(): array
    {
        return [
            'code' => 'POS'.fake()->unique()->numerify('######'),
            'name_ar' => 'وظيفة '.fake()->unique()->numerify('####'),
            'is_active' => true,
        ];
    }
}
