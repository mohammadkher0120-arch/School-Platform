<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    protected $model = Permission::class;

    public function definition(): array
    {
        return [
            'name' => 'fixture.'.fake()->unique()->numerify('######').'.view',
            'group' => 'fixture',
            'display_name_ar' => 'صلاحية '.fake()->unique()->numerify('####'),
        ];
    }
}
