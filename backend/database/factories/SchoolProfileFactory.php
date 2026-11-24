<?php

namespace Database\Factories;

use App\Models\SchoolProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolProfile>
 */
class SchoolProfileFactory extends Factory
{
    protected $model = SchoolProfile::class;

    public function definition(): array
    {
        return [
            'id' => 1,
            'name' => fake()->company().' School',
            'code' => 'SCH'.fake()->numerify('####'),
            'currency_code' => 'USD',
        ];
    }
}
