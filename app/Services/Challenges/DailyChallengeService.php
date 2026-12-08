<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeType;
use App\Jobs\UpdateUserLevel;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

class DailyChallengeService
{
    /**
     * Tracks used by recent daily challenges are not picked again.
     */
    private const RECENT_DAYS_WITHOUT_REPEAT = 60;

    private const POINTS_PER_XP = 25;

    private const STREAK_XP_PER_DAY = 5;

    private const STREAK_XP_MAX_DAYS = 6;

    public function __construct(private ChallengeQuestionBuilder $questionBuilder) {}

    public function forDate(CarbonInterface $date): Challenge
    {
        $existing = $this->find($date);

        if ($existing !== null) {
            return $existing;
        }

        try {
            return Challenge::query()->create([
                'type' => ChallengeType::Daily,
                'play_date' => $date->toDateString(),
                'questions' => $this->questionBuilder->build(excludeTrackIds: $this->recentTrackIds($date)),
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->find($date);
        }
    }

    public function today(): Challenge
    {
        return $this->forDate(today());
    }

    /**
     * Consecutive days with a finished daily challenge, ending today or yesterday.
     */
    public function streakFor(User $user): int
    {
        $playedDates = ChallengeAttempt::query()
            ->join('challenges', 'challenges.id', '=', 'challenge_attempts.challenge_id')
            ->where('challenges.type', ChallengeType::Daily)
            ->where('challenge_attempts.user_id', $user->id)
            ->whereNotNull('challenge_attempts.finished_at')
            ->where('challenges.play_date', '>=', today()->subYear()->toDateString())
            ->orderByDesc('challenges.play_date')
            ->pluck('challenges.play_date')
            ->map(fn (mixed $date): string => substr((string) $date, 0, 10))
            ->flip();

        $day = $playedDates->has(today()->toDateString()) ? today() : today()->subDay();
        $streak = 0;

        while ($playedDates->has($day->toDateString())) {
            $streak++;
            $day = $day->subDay();
        }

        return $streak;
    }

    public function awardXp(ChallengeAttempt $attempt): void
    {
        $streak = $this->streakFor($attempt->user);

        $attempt->update([
            'xp_awarded' => intdiv($attempt->score, self::POINTS_PER_XP)
                + self::STREAK_XP_PER_DAY * min($streak, self::STREAK_XP_MAX_DAYS),
        ]);

        UpdateUserLevel::dispatch($attempt->user, 'score');
    }

    /**
     * @return Collection<int, array{rank: int, user_id: int, name: string, photo: string|null, score: int, correct_count: int}>
     */
    public function leaderboard(Challenge $challenge, int $limit = 10): Collection
    {
        return $challenge->attempts()
            ->whereNotNull('finished_at')
            ->orderByDesc('score')
            ->orderBy('finished_at')
            ->limit($limit)
            ->with('user:id,name,photo_path')
            ->get()
            ->values()
            ->map(fn (ChallengeAttempt $attempt, int $index): array => [
                'rank' => $index + 1,
                'user_id' => $attempt->user_id,
                'name' => $attempt->user?->name ?? __('Unknown'),
                'photo' => $attempt->user?->photo,
                'score' => $attempt->score,
                'correct_count' => $attempt->correct_count,
            ]);
    }

    /**
     * @return array{rank: int, players: int}
     */
    public function rankOf(ChallengeAttempt $attempt): array
    {
        $finished = ChallengeAttempt::query()
            ->where('challenge_id', $attempt->challenge_id)
            ->whereNotNull('finished_at');

        return [
            'rank' => (clone $finished)->where('score', '>', $attempt->score)->count() + 1,
            'players' => $finished->count(),
        ];
    }

    private function find(CarbonInterface $date): ?Challenge
    {
        return Challenge::query()
            ->where('type', ChallengeType::Daily)
            ->whereDate('play_date', $date->toDateString())
            ->first();
    }

    /**
     * @return list<int>
     */
    private function recentTrackIds(CarbonInterface $date): array
    {
        return Challenge::query()
            ->where('type', ChallengeType::Daily)
            ->whereDate('play_date', '>=', $date->copy()->subDays(self::RECENT_DAYS_WITHOUT_REPEAT)->toDateString())
            ->pluck('questions')
            ->flatMap(fn (array $questions): array => array_column($questions, 'track_id'))
            ->unique()
            ->values()
            ->all();
    }
}
