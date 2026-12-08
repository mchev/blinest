<?php

namespace Database\Factories;

use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChallengeAttempt>
 */
class ChallengeAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'challenge_id' => Challenge::factory(),
            'user_id' => User::factory(),
            'answers' => [],
        ];
    }

    public function finished(int $score, int $correctCount = 5): static
    {
        return $this->state(fn (): array => [
            'score' => $score,
            'correct_count' => $correctCount,
            'current_question' => 10,
            'finished_at' => now(),
        ]);
    }
}
