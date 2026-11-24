<?php

namespace Database\Factories;

use App\Models\StaffMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StaffMember>
 */
class StaffMemberFactory extends Factory
{
    protected $model = StaffMember::class;

    public function definition(): array
    {
        return [
            'employee_number' => 'STF'.fake()->unique()->numerify('######'),
            'name_ar' => fake('ar_SA')->name(),
            'name_en' => fake()->name(),
            'gender' => fake()->randomElement(['male', 'female']),
            'is_active' => true,
        ];
    }
}
