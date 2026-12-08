<?php

namespace Database\Factories;

use App\Enums\ChallengeType;
use App\Models\Challenge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Challenge>
 */
class ChallengeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => ChallengeType::Daily,
            'play_date' => today(),
            'questions' => $this->fakeQuestions(10),
        ];
    }

    public function duel(?User $creator = null): static
    {
        return $this->state(fn (): array => [
            'type' => ChallengeType::Duel,
            'play_date' => null,
            'creator_id' => $creator?->id ?? User::factory(),
            'expires_at' => now()->addDays(7),
        ]);
    }

    public function withQuestions(int $count): static
    {
        return $this->state(fn (): array => ['questions' => $this->fakeQuestions($count)]);
    }

    /**
     * @return list<array{track_id: int, answer: int, options: list<array{track_id: int, title: string, artist: string}>}>
     */
    private function fakeQuestions(int $count): array
    {
        return collect(range(1, $count))
            ->map(function (int $index): array {
                $options = collect(range(0, 3))
                    ->map(fn (int $option): array => [
                        'track_id' => $index * 10 + $option,
                        'title' => fake()->sentence(3),
                        'artist' => fake()->name(),
                    ])
                    ->all();

                return [
                    'track_id' => $options[0]['track_id'],
                    'answer' => 0,
                    'options' => $options,
                ];
            })
            ->all();
    }
}
