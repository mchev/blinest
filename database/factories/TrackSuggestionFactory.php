<?php

namespace Database\Factories;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionSource;
use App\Enums\TrackSuggestionStatus;
use App\Models\Room;
use App\Models\TrackSuggestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrackSuggestion>
 */
class TrackSuggestionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'source' => TrackSuggestionSource::User,
            'kind' => TrackSuggestionKind::Track,
            'status' => TrackSuggestionStatus::Pending,
            'query' => $this->faker->name().' - '.$this->faker->words(3, true),
        ];
    }

    /**
     * A suggestion matched with a Deezer track and waiting for a moderator.
     */
    public function matched(): static
    {
        return $this->state(function () {
            $artist = $this->faker->name();
            $title = $this->faker->words(3, true);

            return [
                'status' => TrackSuggestionStatus::NeedsReview,
                'provider' => 'deezer',
                'provider_id' => (string) $this->faker->unique()->numberBetween(1000, 9999999),
                'provider_url' => 'https://www.deezer.com/track/1',
                'artist_name' => $artist,
                'track_name' => $title,
                'artwork_url' => 'https://cdn.example.com/cover.jpg',
                'popularity' => 500000,
                'match_score' => 100,
                'match_key' => mb_strtolower($artist.'|'.$title),
                'checks' => ['not_enough_requests'],
            ];
        });
    }

    public function message(): static
    {
        return $this->state(fn () => [
            'kind' => TrackSuggestionKind::Message,
            'status' => TrackSuggestionStatus::NeedsReview,
            'query' => null,
            'body' => $this->faker->sentence(12),
        ]);
    }
}
