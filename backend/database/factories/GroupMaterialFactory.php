<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use App\Models\GroupMaterial;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GroupMaterial>
 */
final class GroupMaterialFactory extends Factory
{
    protected $model = GroupMaterial::class;

    public function definition(): array
    {
        return [
            'group_id' => Group::factory(),
            'uploaded_by' => User::factory(),
            'title' => 'Lecture '.fake()->numberBetween(1, 40),
            'description' => fake()->sentence(),
            'type' => 'link',
            'external_url' => 'https://videos.example.test/'.fake()->uuid(),
            'sort_order' => 0,
            'published_at' => now()->subHour(),
        ];
    }
}
