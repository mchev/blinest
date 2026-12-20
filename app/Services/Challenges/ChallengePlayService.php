<?php

namespace App\Services\Challenges;

use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Server-authoritative engine shared by the daily challenge and duels.
 *
 * The client never knows the answer before submitting, and the elapsed time
 * is measured on the server from the moment the question was served.
 */
class ChallengePlayService
{
    public const QUESTION_MS = 20_000;

    public const BASE_POINTS = 100;

    public const SPEED_POINTS = 100;

    public const COMBO_STEP_POINTS = 20;

    public const COMBO_MAX_STEPS = 5;

    /**
     * Network latency and audio buffering allowance.
     */
    private const GRACE_MS = 2_500;

    public function __construct(
        private DailyChallengeService $dailyChallenges,
        private DuelService $duels,
    ) {}

    public function canPlay(Challenge $challenge, User $user): bool
    {
        if ($challenge->isDaily()) {
            return $challenge->play_date?->isToday() ?? false;
        }

        if ($challenge->isExpired()) {
            return false;
        }

        return $challenge->involves($user) || $challenge->opponent_id === null;
    }

    public function start(Challenge $challenge, User $user): ChallengeAttempt
    {
        if ($challenge->isDuel() && ! $challenge->involves($user)) {
            $this->duels->claim($challenge, $user);
        }

        try {
            return ChallengeAttempt::query()->firstOrCreate(
                ['challenge_id' => $challenge->id, 'user_id' => $user->id],
                ['answers' => []],
            );
        } catch (UniqueConstraintViolationException) {
            return ChallengeAttempt::query()
                ->where('challenge_id', $challenge->id)
                ->where('user_id', $user->id)
                ->firstOrFail();
        }
    }

    /**
     * Serve the current question and start its server-side clock (once).
     *
     * @return array{index: int, total: int, preview_url: string|null, options: list<array{title: string, artist: string}>, remaining_ms: int, duration_ms: int}|null
     */
    public function currentQuestion(ChallengeAttempt $attempt): ?array
    {
        $challenge = $attempt->challenge;

        if ($attempt->isFinished() || $attempt->current_question >= $challenge->questionCount()) {
            return null;
        }

        if ($attempt->question_started_ms === null) {
            $attempt->update(['question_started_ms' => $this->nowMs()]);
        }

        return $this->questionPayload($challenge, $attempt->current_question, $attempt->question_started_ms);
    }

    /**
     * What the client sees of a question: never the answer nor the track ids.
     *
     * @return array{index: int, total: int, preview_url: string|null, options: list<array{title: string, artist: string}>, remaining_ms: int, duration_ms: int}
     */
    public function questionPayload(Challenge $challenge, int $index, int $startedMs): array
    {
        $question = $challenge->questions[$index];
        $elapsedMs = $this->nowMs() - $startedMs;

        return [
            'index' => $index,
            'total' => $challenge->questionCount(),
            'preview_url' => Track::query()->find($question['track_id'])?->audio,
            'options' => collect($question['options'])
                ->map(fn (array $option): array => ['title' => $option['title'], 'artist' => $option['artist']])
                ->all(),
            'remaining_ms' => max(0, self::QUESTION_MS - $elapsedMs),
            'duration_ms' => self::QUESTION_MS,
        ];
    }

    public function isInTime(int $elapsedMs): bool
    {
        return $elapsedMs <= self::QUESTION_MS + self::GRACE_MS;
    }

    public function nowMs(): int
    {
        return (int) now()->getPreciseTimestamp(3);
    }

    /**
     * @return array{correct: bool, points: int, breakdown: array{base: int, speed: int, combo: int}|null, combo: int, answer: int, choice: int|null, score: int, correct_count: int, finished: bool, track: array{title: string, artist: string, artwork_url: string|null}}
     *
     * @throws ValidationException
     */
    public function answer(ChallengeAttempt $attempt, int $questionIndex, ?int $choice): array
    {
        $reveal = DB::transaction(function () use ($attempt, $questionIndex, $choice): array {
            /** @var ChallengeAttempt $lockedAttempt */
            $lockedAttempt = ChallengeAttempt::query()->lockForUpdate()->findOrFail($attempt->id);
            $challenge = $attempt->challenge;

            if ($lockedAttempt->isFinished()
                || $lockedAttempt->question_started_ms === null
                || $lockedAttempt->current_question !== $questionIndex) {
                throw ValidationException::withMessages(['question' => __('This question has already been answered.')]);
            }

            $question = $challenge->questions[$questionIndex];
            $elapsedMs = max(0, $this->nowMs() - $lockedAttempt->question_started_ms);
            $isInTime = $this->isInTime($elapsedMs);
            $isCorrect = $isInTime && $choice === $question['answer'];

            $answers = $lockedAttempt->answers ?? [];
            $combo = $isCorrect ? $this->trailingCombo($answers) + 1 : 0;
            $breakdown = $isCorrect ? $this->breakdownFor($elapsedMs, $combo) : null;
            $points = $breakdown ? array_sum($breakdown) : 0;

            $answers[] = [
                'choice' => $choice,
                'correct' => $isCorrect,
                'points' => $points,
                'ms' => min($elapsedMs, self::QUESTION_MS),
            ];

            $nextQuestion = $questionIndex + 1;
            $isFinished = $nextQuestion >= $challenge->questionCount();

            $lockedAttempt->update([
                'answers' => $answers,
                'score' => $lockedAttempt->score + $points,
                'correct_count' => $lockedAttempt->correct_count + ($isCorrect ? 1 : 0),
                'current_question' => $nextQuestion,
                'question_started_ms' => null,
                'finished_at' => $isFinished ? now() : null,
            ]);

            $attempt->setRawAttributes($lockedAttempt->getAttributes(), true);

            return [
                'correct' => $isCorrect,
                'points' => $points,
                'breakdown' => $breakdown,
                'combo' => $combo,
                'answer' => $question['answer'],
                'choice' => $choice,
                'score' => $lockedAttempt->score,
                'correct_count' => $lockedAttempt->correct_count,
                'finished' => $isFinished,
                'track' => $this->revealTrack($question),
            ];
        });

        if ($reveal['finished']) {
            $this->finish($attempt);
        }

        return $reveal;
    }

    /**
     * @return array{score: int, correct_count: int, total: int, xp: int, outcome: string|null, questions: list<array{title: string, artist: string, artwork_url: string|null, correct: bool, points: int, ms: int|null}>}
     */
    public function results(ChallengeAttempt $attempt): array
    {
        $challenge = $attempt->challenge;
        $artworks = Track::query()
            ->whereIn('id', array_column($challenge->questions, 'track_id'))
            ->pluck('artwork_url', 'id');
        $answers = $attempt->answers ?? [];

        return [
            'score' => $attempt->score,
            'correct_count' => $attempt->correct_count,
            'total' => $challenge->questionCount(),
            'xp' => $attempt->xp_awarded,
            'outcome' => $attempt->outcome,
            'questions' => collect($challenge->questions)
                ->map(function (array $question, int $index) use ($answers, $artworks): array {
                    $correctOption = $question['options'][$question['answer']];

                    return [
                        'title' => $correctOption['title'],
                        'artist' => $correctOption['artist'],
                        'artwork_url' => $artworks[$question['track_id']] ?? null,
                        'correct' => (bool) ($answers[$index]['correct'] ?? false),
                        'points' => (int) ($answers[$index]['points'] ?? 0),
                        'ms' => $answers[$index]['ms'] ?? null,
                    ];
                })
                ->all(),
        ];
    }

    /**
     * Results plus what each mode adds around them (ranking, streak, rival).
     *
     * @return array<string, mixed>
     */
    public function summary(ChallengeAttempt $attempt, User $viewer): array
    {
        $challenge = $attempt->challenge;
        $summary = ['results' => $this->results($attempt)];

        if ($challenge->isDaily()) {
            return [
                ...$summary,
                ...$this->dailyChallenges->rankOf($attempt),
                'streak' => $this->dailyChallenges->streakFor($viewer),
                'leaderboard' => $this->dailyChallenges->leaderboard($challenge),
            ];
        }

        $challenge->refresh();
        $rivalAttempt = $challenge->resolved_at !== null
            ? $challenge->attempts()->where('user_id', '!=', $viewer->id)->first()
            : null;

        return [
            ...$summary,
            'duel' => $this->duels->present($challenge, $viewer),
            'rival_results' => $rivalAttempt ? $this->results($rivalAttempt) : null,
        ];
    }

    /**
     * Points of a correct answer: base, speed bonus and combo bonus.
     *
     * @return array{base: int, speed: int, combo: int}
     */
    public function breakdownFor(int $elapsedMs, int $combo): array
    {
        $speedRatio = 1 - min($elapsedMs, self::QUESTION_MS) / self::QUESTION_MS;
        $comboSteps = min(max($combo - 1, 0), self::COMBO_MAX_STEPS);

        return [
            'base' => self::BASE_POINTS,
            'speed' => (int) round(self::SPEED_POINTS * $speedRatio),
            'combo' => $comboSteps * self::COMBO_STEP_POINTS,
        ];
    }

    private function finish(ChallengeAttempt $attempt): void
    {
        if ($attempt->challenge->isDaily()) {
            $this->dailyChallenges->awardXp($attempt);

            return;
        }

        $this->duels->resolve($attempt->challenge);
    }

    /**
     * @param  array<int, array{correct: bool}>  $answers
     */
    public function trailingCombo(array $answers): int
    {
        $combo = 0;

        foreach (array_reverse($answers) as $answer) {
            if (! $answer['correct']) {
                break;
            }
            $combo++;
        }

        return $combo;
    }

    /**
     * @param  array{track_id: int, answer: int, options: array<int, array{title: string, artist: string}>}  $question
     * @return array{title: string, artist: string, artwork_url: string|null}
     */
    public function revealTrack(array $question): array
    {
        $correctOption = $question['options'][$question['answer']];

        return [
            'title' => $correctOption['title'],
            'artist' => $correctOption['artist'],
            'artwork_url' => Track::query()->whereKey($question['track_id'])->value('artwork_url'),
        ];
    }
}
