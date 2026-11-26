<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Group;
use App\Models\GroupSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GroupSession>
 */
final class GroupSessionFactory extends Factory
{
    protected $model = GroupSession::class;

    public function definition(): array
    {
        return [
            'group_id' => Group::factory(),
            'session_date' => now()->toDateString(),
            'topic' => fake()->sentence(3),
            'created_by' => User::factory(),
        ];
    }
}
