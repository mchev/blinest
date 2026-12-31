<?php

namespace App\Services\Challenges;

use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Replays a daily challenge "for fun" once the real attempt is behind the player.
 *
 * The run lives in the cache only: nothing is written to challenge_attempts, so
 * the leaderboard, rank, streak, XP and level can never see it.
 */
class ChallengePracticeService
{
    private const TTL_HOURS = 6;

    public function __construct(private ChallengePlayService $play) {}

    /**
     * A daily can be replayed once the player finished it, or once its day is over.
     */
    public function canPractice(Challenge $challenge, User $user): bool
    {
        if (! $challenge->isDaily() || $challenge->play_date === null || $challenge->play_date->isFuture()) {
            return false;
        }

        if ($challenge->play_date->isBefore(today())) {
            return true;
        }

        return $challenge->attempts()
            ->where('user_id', $user->id)
            ->whereNotNull('finished_at')
            ->exists();
    }

    /**
     * Serve the current practice question, starting a new run when asked or when none exists.
     *
     * @return array{finished: true, summary: array<string, mixed>}|array{finished: false, question: array<string, mixed>|null}
     */
    public function question(Challenge $challenge, User $user, bool $restart): array
    {
        $run = $restart ? null : $this->load($challenge, $user);
        $run ??= $this->freshRun();

        $attempt = $this->toAttempt($challenge, $user, $run);

        if ($attempt->isFinished() || $attempt->current_question >= $challenge->questionCount()) {
            return ['finished' => true, 'summary' => $this->summary($attempt)];
        }

        if ($run['question_started_ms'] === null) {
            $run['question_started_ms'] = $this->play->nowMs();
        }

        $this->store($challenge, $user, $run);

        return [
            'finished' => false,
            'question' => $this->play->questionPayload($challenge, $run['current_question'], $run['question_started_ms']),
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function answer(Challenge $challenge, User $user, int $questionIndex, ?int $choice): array
    {
        $run = $this->load($challenge, $user);

        if ($run === null
            || $run['finished']
            || $run['question_started_ms'] === null
            || $run['current_question'] !== $questionIndex) {
            throw ValidationException::withMessages(['question' => __('This question has already been answered.')]);
        }

        $question = $challenge->questions[$questionIndex];
        $elapsedMs = max(0, $this->play->nowMs() - $run['question_started_ms']);
        $isCorrect = $this->play->isInTime($elapsedMs) && $choice === $question['answer'];

        $combo = $isCorrect ? $this->play->trailingCombo($run['answers']) + 1 : 0;
        $breakdown = $isCorrect ? $this->play->breakdownFor($elapsedMs, $combo) : null;
        $points = $breakdown ? array_sum($breakdown) : 0;

        $run['answers'][] = [
            'choice' => $choice,
            'correct' => $isCorrect,
            'points' => $points,
            'ms' => min($elapsedMs, ChallengePlayService::QUESTION_MS),
        ];
        $run['score'] += $points;
        $run['correct_count'] += $isCorrect ? 1 : 0;
        $run['current_question'] = $questionIndex + 1;
        $run['question_started_ms'] = null;
        $run['finished'] = $run['current_question'] >= $challenge->questionCount();

        $this->store($challenge, $user, $run);

        $reveal = [
            'correct' => $isCorrect,
            'points' => $points,
            'breakdown' => $breakdown,
            'combo' => $combo,
            'answer' => $question['answer'],
            'choice' => $choice,
            'score' => $run['score'],
            'correct_count' => $run['correct_count'],
            'finished' => $run['finished'],
            'track' => $this->play->revealTrack($question),
        ];

        if ($run['finished']) {
            $reveal['summary'] = $this->summary($this->toAttempt($challenge, $user, $run));
        }

        return $reveal;
    }

    /**
     * @return array{practice: true, results: array<string, mixed>}
     */
    private function summary(ChallengeAttempt $attempt): array
    {
        return ['practice' => true, 'results' => $this->play->results($attempt)];
    }

    /**
     * An unsaved attempt so the shared results presenter can read the run.
     *
     * @param  array{current_question: int, question_started_ms: int|null, answers: list<array<string, mixed>>, score: int, correct_count: int, finished: bool}  $run
     */
    private function toAttempt(Challenge $challenge, User $user, array $run): ChallengeAttempt
    {
        $attempt = new ChallengeAttempt([
            'challenge_id' => $challenge->id,
            'user_id' => $user->id,
            'score' => $run['score'],
            'correct_count' => $run['correct_count'],
            'current_question' => $run['current_question'],
            'answers' => $run['answers'],
            'xp_awarded' => 0,
            'finished_at' => $run['finished'] ? now() : null,
        ]);

        return $attempt->setRelation('challenge', $challenge);
    }

    /**
     * @return array{current_question: int, question_started_ms: int|null, answers: list<array<string, mixed>>, score: int, correct_count: int, finished: bool}
     */
    private function freshRun(): array
    {
        return [
            'current_question' => 0,
            'question_started_ms' => null,
            'answers' => [],
            'score' => 0,
            'correct_count' => 0,
            'finished' => false,
        ];
    }

    /**
     * @return array{current_question: int, question_started_ms: int|null, answers: list<array<string, mixed>>, score: int, correct_count: int, finished: bool}|null
     */
    private function load(Challenge $challenge, User $user): ?array
    {
        return Cache::get($this->key($challenge, $user));
    }

    /**
     * @param  array{current_question: int, question_started_ms: int|null, answers: list<array<string, mixed>>, score: int, correct_count: int, finished: bool}  $run
     */
    private function store(Challenge $challenge, User $user, array $run): void
    {
        Cache::put($this->key($challenge, $user), $run, now()->addHours(self::TTL_HOURS));
    }

    private function key(Challenge $challenge, User $user): string
    {
        return "challenge-practice:{$challenge->id}:{$user->id}";
    }
}
