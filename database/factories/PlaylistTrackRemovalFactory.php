<?php

namespace Database\Factories;

use App\Models\Playlist;
use App\Models\PlaylistTrackRemoval;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaylistTrackRemoval>
 */
class PlaylistTrackRemovalFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'playlist_id' => fn () => Playlist::query()->create(['name' => fake()->words(2, true), 'user_id' => User::factory()->create()->id])->id,
            'provider' => 'deezer',
            'provider_id' => (string) fake()->unique()->numberBetween(1, 99999999),
            'artist_name' => fake()->name(),
            'track_name' => fake()->sentence(3),
            'removed_by' => User::factory(),
        ];
    }
}
