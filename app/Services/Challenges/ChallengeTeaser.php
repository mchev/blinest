<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeType;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use RuntimeException;

/**
 * What the home page shows about the daily challenge and duels.
 */
class ChallengeTeaser
{
    public function __construct(private DailyChallengeService $dailyChallenges) {}

    /**
     * @return array{can_play: bool, daily: array{available: bool, players: int, played: bool, score: int|null, resets_at: string}, streak: int, duels_waiting: int}
     */
    public function for(?User $user): array
    {
        $canPlay = $user !== null && ! $user->isGuest();

        try {
            $today = $this->dailyChallenges->today();
        } catch (RuntimeException) {
            $today = null;
        }

        $myAttempt = $today && $canPlay
            ? ChallengeAttempt::query()->where('challenge_id', $today->id)->where('user_id', $user->id)->whereNotNull('finished_at')->first()
            : null;

        return [
            'can_play' => $canPlay,
            'daily' => [
                'available' => $today !== null,
                'players' => $today ? $today->attempts()->whereNotNull('finished_at')->count() : 0,
                'played' => $myAttempt !== null,
                'score' => $myAttempt?->score,
                'resets_at' => today()->addDay()->toIso8601String(),
            ],
            'streak' => $canPlay ? $this->dailyChallenges->streakFor($user) : 0,
            'reminder_enabled' => $canPlay && $user->wantsDailyReminder(),
            'duels_waiting' => $canPlay ? $this->duelsWaitingFor($user) : 0,
        ];
    }

    /**
     * Open duels the user still has to play.
     */
    private function duelsWaitingFor(User $user): int
    {
        return Challenge::query()
            ->where('type', ChallengeType::Duel)
            ->whereNull('resolved_at')
            ->where('expires_at', '>', now())
            ->where(fn ($query) => $query->where('creator_id', $user->id)->orWhere('opponent_id', $user->id))
            ->whereDoesntHave('attempts', fn ($query) => $query->where('user_id', $user->id)->whereNotNull('finished_at'))
            ->count();
    }
}
