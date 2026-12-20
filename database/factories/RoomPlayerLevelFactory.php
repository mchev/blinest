<?php

namespace Database\Factories;

use App\Enums\PlayerLevel;
use App\Models\Room;
use App\Models\RoomPlayerLevel;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomPlayerLevel>
 */
class RoomPlayerLevelFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'room_id' => Room::factory(),
            'player_level' => fake()->randomElement(PlayerLevel::cases()),
        ];
    }
}
