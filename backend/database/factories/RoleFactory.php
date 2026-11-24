<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    protected $model = Role::class;

    public function definition(): array
    {
        return [
            'name' => 'role-'.fake()->unique()->numerify('######'),
            'display_name_ar' => 'دور '.fake()->unique()->numerify('####'),
        ];
    }
}
