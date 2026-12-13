<?php

namespace App\Services;

use App\Enums\AnswerMode;
use App\Enums\PlayerLevel;
use App\Models\Round;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use App\Services\Tracks\TrackAnswerCacheService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * Player levels in a round: the level each player plays with, the assists it gives them
 * (hint, first letters, multiple choice) and how each answer was found.
 *
 * Assists never reach the browser before their time: they are computed from the server clock.
 * One instance per request (see AppServiceProvider): a player's level is read from Redis once.
 */
class RoundPlayerLevelService
{
    private const REDIS_TTL = 3600;

    private const ARTIST_TYPE = 'Artist';

    private const TITLE_TYPE = 'Title';

    /** @var array<string, PlayerLevel> levels already read in this request, by "round:user" */
    private array $levels = [];

    public function __construct(private TrackAnswerCacheService $trackAnswers) {}

    /**
     * The level is locked for the whole round at the player's first action in it:
     * a change made during a round applies from the next one.
     */
    public function playerLevel(Round $round, User $user): PlayerLevel
    {
        return $this->levels["{$round->id}:{$user->id}"] ??= $this->lockedLevel($round->id, $user);
    }

    /**
     * @return array<int, int> user id => level played during the round
     */
    public function playerLevels(int $roundId): array
    {
        $levels = Redis::hgetall($this->levelsKey($roundId)) ?: [];

        return collect($levels)
            ->mapWithKeys(fn ($level, $userId) => [(int) $userId => (int) $level])
            ->all();
    }

    /**
     * How the player found this answer: from the multiple choice, after one of their level's assists
     * pointed to it (the hint, or the first letters of this very answer), or alone.
     */
    public function answerMode(Round $round, User $user, Track $track, TrackAnswer $answer, float $time, bool $fromChoices = false): AnswerMode
    {
        if ($fromChoices || $this->isInOpenedChoices($round->id, $user->id, $track->id, $answer->id)) {
            return AnswerMode::Choices;
        }

        $schedule = $this->schedule($this->playerLevel($round, $user), $track, (int) $round->room->track_duration);

        foreach ($schedule as $step) {
            if ($step['at'] <= $time && ($step['kind'] === 'hint' || $this->letterType($step['kind']) === $answer->type?->name)) {
                return AnswerMode::Assisted;
            }
        }

        return AnswerMode::Unaided;
    }

    /**
     * The assists of the player's level on the current track, those shown so far included.
     * The elapsed time is returned so the browser times its next requests on the server clock.
     *
     * @param  list<int>  $foundAnswerIds
     * @return array{level: int, elapsed: float, schedule: list<array{kind: string, at: float}>, hint: string|null, letters: list<array{answer_id: int, mask: string}>, choosable: list<int>, choices: list<array<string, mixed>>|null, points: array<string, float>}
     */
    public function assists(Round $round, User $user, Track $track, float $elapsed, array $foundAnswerIds): array
    {
        $level = $this->playerLevel($round, $user);
        $schedule = $this->schedule($level, $track, (int) $round->room->track_duration);
        $shownTypes = $this->shownLetterTypes($schedule, $elapsed);
        $openedIds = $this->openedChoiceIds($round->id, $user->id, $track->id);

        $letters = $this->remainingAnswers($track, $foundAnswerIds)
            ->filter(fn (TrackAnswer $answer) => in_array($answer->type?->name, $shownTypes, true)
                && ! in_array($answer->id, $openedIds, true))
            ->map(fn (TrackAnswer $answer) => ['answer_id' => $answer->id, 'mask' => $this->firstLetters((string) $answer->value)])
            ->values()
            ->all();

        $hintStep = collect($schedule)->firstWhere('kind', 'hint');

        return [
            'level' => $level->value,
            'elapsed' => round($elapsed, 2),
            'schedule' => $schedule,
            'hint' => $hintStep !== null && $hintStep['at'] <= $elapsed ? $track->hint : null,
            'letters' => $letters,
            'choosable' => $this->choosableAnswers($round, $user, $track, $elapsed, $foundAnswerIds, $openedIds)->pluck('id')->values()->all(),
            'choices' => $openedIds === [] ? null : $this->storedChoices($round->id, $user->id, $track->id),
            'points' => collect(AnswerMode::cases())->mapWithKeys(fn (AnswerMode $mode) => [$mode->value => $mode->pointsShare()])->all(),
        ];
    }

    /**
     * Opens the multiple choice of one answer (Easy level): four options, one try.
     * Each answer gets its first letters or the multiple choice, never both: it can only be opened before
     * the answer's letters show, and from then on the answer counts as found with the multiple choice.
     *
     * @param  list<int>  $foundAnswerIds
     * @return list<array{answer_id: int, name: string|null, options: list<string>, tried: bool}>|null every multiple choice opened on the track, null when this answer cannot have one
     */
    public function openChoices(Round $round, User $user, Track $track, int $answerId, float $elapsed, array $foundAnswerIds): ?array
    {
        if (! $this->isInOpenedChoices($round->id, $user->id, $track->id, $answerId)) {
            $openedIds = $this->openedChoiceIds($round->id, $user->id, $track->id);
            $answer = $this->choosableAnswers($round, $user, $track, $elapsed, $foundAnswerIds, $openedIds)->firstWhere('id', $answerId);

            if ($answer === null) {
                return null;
            }

            $key = $this->choicesKey($round->id, $user->id, $track->id);
            Redis::hset($key, (string) $answer->id, json_encode([
                'name' => $answer->type?->name,
                'correct' => (string) $answer->value,
                'options' => collect([(string) $answer->value, ...$this->decoys($round, $track, $answer)])->shuffle()->values()->all(),
            ]));
            Redis::expire($key, self::REDIS_TTL);
        }

        return $this->storedChoices($round->id, $user->id, $track->id);
    }

    /**
     * One try per answer: a wrong option loses it for this track.
     *
     * @return 'correct'|'wrong'|'invalid'
     */
    public function choose(Round $round, User $user, Track $track, int $answerId, string $option): string
    {
        $stored = Redis::hget($this->choicesKey($round->id, $user->id, $track->id), (string) $answerId);

        if (! $stored) {
            return 'invalid';
        }

        $triedKey = $this->triedKey($round->id, $user->id, $track->id);
        $isFirstTry = (bool) Redis::sadd($triedKey, $answerId);
        Redis::expire($triedKey, self::REDIS_TTL);

        if (! $isFirstTry) {
            return 'invalid';
        }

        $choice = json_decode($stored, true);

        return $option === ($choice['correct'] ?? null) ? 'correct' : 'wrong';
    }

    /**
     * Answers already tried in the multiple choice: a right option found them, a wrong one lost them.
     * Either way, typing them no longer counts.
     *
     * @return list<int>
     */
    public function triedAnswerIds(int $roundId, int $userId, int $trackId): array
    {
        return array_map('intval', Redis::smembers($this->triedKey($roundId, $userId, $trackId)) ?: []);
    }

    public function cleanup(int $roundId): void
    {
        Redis::del($this->levelsKey($roundId));
    }

    private function lockedLevel(int $roundId, User $user): PlayerLevel
    {
        $key = $this->levelsKey($roundId);
        $locked = Redis::hget($key, (string) $user->id);

        if ($locked === null || $locked === false) {
            $chosen = $user->player_level ?? PlayerLevel::Medium;
            Redis::hsetnx($key, (string) $user->id, (string) $chosen->value);
            Redis::expire($key, self::REDIS_TTL);
            $locked = Redis::hget($key, (string) $user->id);
        }

        return PlayerLevel::tryFrom((int) $locked) ?? PlayerLevel::Medium;
    }

    /**
     * When each assist of the level shows, in seconds after the start of the track.
     * The hint only exists on tracks that have one.
     *
     * @return list<array{kind: string, at: float}>
     */
    private function schedule(PlayerLevel $level, Track $track, int $duration): array
    {
        return collect(['hint', 'artist_letter', 'title_letter'])
            ->reject(fn (string $kind) => $kind === 'hint' && ! $track->hint)
            ->map(fn (string $kind) => ['kind' => $kind, 'at' => $level->assistAt($kind)])
            ->reject(fn (array $step) => $step['at'] === null)
            ->map(fn (array $step) => ['kind' => $step['kind'], 'at' => round($step['at'] * $duration, 2)])
            ->sortBy('at')
            ->values()
            ->all();
    }

    /**
     * The answer type whose first letters an assist shows, null for the hint.
     */
    private function letterType(string $kind): ?string
    {
        return match ($kind) {
            'artist_letter' => self::ARTIST_TYPE,
            'title_letter' => self::TITLE_TYPE,
            default => null,
        };
    }

    /**
     * Answer types whose first letters have shown by this time.
     *
     * @param  list<array{kind: string, at: float}>  $schedule
     * @return list<string>
     */
    private function shownLetterTypes(array $schedule, float $elapsed): array
    {
        return collect($schedule)
            ->filter(fn (array $step) => $step['at'] <= $elapsed)
            ->map(fn (array $step) => $this->letterType($step['kind']))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Answers that may still get a multiple choice: not found, not already in one, their first letters
     * not shown yet, and with enough wrong options not to give them away.
     *
     * @param  list<int>  $foundAnswerIds
     * @param  list<int>  $openedIds  answers whose multiple choice is already open
     * @return Collection<int, TrackAnswer>
     */
    private function choosableAnswers(Round $round, User $user, Track $track, float $elapsed, array $foundAnswerIds, array $openedIds): Collection
    {
        $level = $this->playerLevel($round, $user);

        if (! $level->hasChoices()) {
            return collect();
        }

        $shownTypes = $this->shownLetterTypes($this->schedule($level, $track, (int) $round->room->track_duration), $elapsed);
        $triedIds = $this->triedAnswerIds($round->id, $user->id, $track->id);

        return $this->remainingAnswers($track, $foundAnswerIds)
            ->reject(fn (TrackAnswer $answer) => in_array($answer->type?->name, $shownTypes, true)
                || in_array($answer->id, $openedIds, true)
                || in_array($answer->id, $triedIds, true)
                || count($this->decoyPool($round, $track, $answer)) < $this->optionsCount() - 1)
            ->values();
    }

    /**
     * @param  list<int>  $foundAnswerIds
     * @return Collection<int, TrackAnswer>
     */
    private function remainingAnswers(Track $track, array $foundAnswerIds): Collection
    {
        return $this->guessableAnswers($track)
            ->reject(fn (TrackAnswer $answer) => in_array($answer->id, $foundAnswerIds, true))
            ->values();
    }

    private function isInOpenedChoices(int $roundId, int $userId, int $trackId, int $answerId): bool
    {
        return (bool) Redis::hexists($this->choicesKey($roundId, $userId, $trackId), (string) $answerId);
    }

    /**
     * @return list<int>
     */
    private function openedChoiceIds(int $roundId, int $userId, int $trackId): array
    {
        return array_map('intval', Redis::hkeys($this->choicesKey($roundId, $userId, $trackId)) ?: []);
    }

    /**
     * Artist and title answers worth points: the only ones every track has.
     *
     * @return Collection<int, TrackAnswer>
     */
    private function guessableAnswers(Track $track): Collection
    {
        return $this->trackAnswers->answersForTrack($track)
            ->filter(fn (TrackAnswer $answer) => (float) $answer->score > 0
                && in_array($answer->type?->name, [self::ARTIST_TYPE, self::TITLE_TYPE], true))
            ->values();
    }

    /**
     * "Take On Me" becomes "T___ O_ M_": the first letter of each word, then one mark per character.
     */
    private function firstLetters(string $value): string
    {
        $value = trim((string) preg_replace('/\s*\([^)]*\)/u', '', $value));

        return (string) preg_replace_callback(
            '/[\p{L}\p{N}]+/u',
            fn (array $word) => mb_substr($word[0], 0, 1).str_repeat('_', mb_strlen($word[0]) - 1),
            $value,
        );
    }

    private function optionsCount(): int
    {
        return max(2, (int) config('player_levels.choices.count'));
    }

    /**
     * Wrong options for the multiple choice of an answer.
     *
     * @return list<string>
     */
    private function decoys(Round $round, Track $track, TrackAnswer $answer): array
    {
        return collect($this->decoyPool($round, $track, $answer))
            ->shuffle()
            ->take($this->optionsCount() - 1)
            ->values()
            ->all();
    }

    /**
     * Every wrong option of the same kind as the answer, taken from the other tracks of the room.
     * Tracks already played in the round are left out: their answers are on screen, so they would be easy to rule out.
     * The same for every player of the round, so it is read from the database once per track and answer kind.
     *
     * @return list<string>
     */
    private function decoyPool(Round $round, Track $track, TrackAnswer $answer): array
    {
        $values = Cache::remember(
            "round:{$round->id}:track:{$track->id}:decoys:{$answer->answer_type_id}",
            self::REDIS_TTL,
            function () use ($round, $track, $answer): array {
                $played = array_slice($round->tracks ?? [], 0, max(0, (int) $round->current - 1));

                return TrackAnswer::query()
                    ->where('answer_type_id', $answer->answer_type_id)
                    ->whereIn('track_id', $round->room->tracks()->select('id'))
                    ->whereNotIn('track_id', [$track->id, ...$played])
                    ->distinct()
                    ->limit(200)
                    ->pluck('value')
                    ->map(fn ($value) => trim((string) $value))
                    ->reject(fn (string $value) => $value === '')
                    ->unique(fn (string $value) => mb_strtolower($value))
                    ->values()
                    ->all();
            },
        );

        $correct = mb_strtolower(trim((string) $answer->value));

        return array_values(array_filter($values, fn (string $value) => mb_strtolower($value) !== $correct));
    }

    /**
     * @return list<array{answer_id: int, name: string|null, options: list<string>, tried: bool}>
     */
    private function storedChoices(int $roundId, int $userId, int $trackId): array
    {
        $stored = Redis::hgetall($this->choicesKey($roundId, $userId, $trackId)) ?: [];
        $tried = array_map('intval', Redis::smembers($this->triedKey($roundId, $userId, $trackId)) ?: []);

        return collect($stored)
            ->map(function (string $json, $answerId) use ($tried): array {
                $choice = json_decode($json, true);

                return [
                    'answer_id' => (int) $answerId,
                    'name' => $choice['name'] ?? null,
                    'options' => $choice['options'] ?? [],
                    'tried' => in_array((int) $answerId, $tried, true),
                ];
            })
            ->values()
            ->all();
    }

    private function levelsKey(int $roundId): string
    {
        return "round:{$roundId}:levels";
    }

    private function choicesKey(int $roundId, int $userId, int $trackId): string
    {
        return "round:{$roundId}:choices:{$userId}:{$trackId}";
    }

    private function triedKey(int $roundId, int $userId, int $trackId): string
    {
        return "round:{$roundId}:choices_tried:{$userId}:{$trackId}";
    }
}
