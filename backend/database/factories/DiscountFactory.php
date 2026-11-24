<?php

namespace Database\Factories;

use App\Models\Discount;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Discount>
 */
class DiscountFactory extends Factory
{
    protected $model = Discount::class;

    public function definition(): array
    {
        return [
            'code' => 'DSC'.fake()->unique()->numerify('######'),
            'name_ar' => 'خصم '.fake()->unique()->numerify('####'),
            'kind' => 'percentage',
            'value' => '10.00',
            'is_scholarship' => false,
            'is_active' => true,
        ];
    }
}
