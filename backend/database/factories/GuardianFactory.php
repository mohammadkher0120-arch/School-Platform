<?php

namespace Database\Factories;

use App\Models\Guardian;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Guardian>
 */
class GuardianFactory extends Factory
{
    protected $model = Guardian::class;

    public function definition(): array
    {
        return [
            'name_ar' => fake('ar_SA')->name(),
            'name_en' => fake()->name(),
            'national_id' => 'GN'.fake()->unique()->numerify('##########'),
            'primary_phone' => '07'.fake()->numerify('########'),
            'email' => fake()->unique()->safeEmail(),
            'is_active' => true,
        ];
    }
}
