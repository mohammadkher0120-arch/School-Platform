<?php

namespace Database\Factories;

use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    protected $model = Room::class;

    public function definition(): array
    {
        return [
            'code' => 'RM'.fake()->unique()->numerify('######'),
            'name_ar' => 'قاعة '.fake()->unique()->numerify('####'),
            'room_type' => 'classroom',
            'capacity' => 30,
            'is_active' => true,
        ];
    }
}
