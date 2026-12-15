<?php

namespace App\Services;

use App\Enums\AnswerMode;
use App\Enums\PlayerLevel;
use App\Models\Round;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use App\Services\Answers\AnswerMatcher;
use App\Services\Tracks\TrackAnswerCacheService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

/**
 * Player levels in a round: the level each player plays with, the assists it gives them
 * (hint, first letters, multiple choice) and how each answer was found.
 * First letters and multiple choice only go to the answer types the room chose (AssistedAnswerTypes).
 *
 * Assists never reach the browser before their time: they are computed from the server clock.
 * One instance per request (see AppServiceProvider): a player's level is read from Redis once.
 */
class RoundPlayerLevelService
{
    private const REDIS_TTL = 3600;

    /** The letter assists, in the order of the room's assisted answer types (main one first). */
    private const LETTER_KINDS = ['main_letter', 'second_letter'];

    /** @var array<string, PlayerLevel> levels already read in this request, by "round:user" */
    private array $levels = [];

    /** @var array<string, Collection<int, TrackAnswer>> assisted answers already read in this request, by "round:track" */
    private array $guessable = [];

    public function __construct(
        private TrackAnswerCacheService $trackAnswers,
        private AssistedAnswerTypes $assistedTypes,
        private AnswerMatcher $answerMatcher,
    ) {}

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

        $schedule = $this->schedule($this->playerLevel($round, $user), $round, $track);

        foreach ($schedule as $step) {
            if ($step['at'] <= $time && ($step['kind'] === 'hint' || ($step['type_id'] ?? null) === (int) $answer->answer_type_id)) {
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
     * @return array{level: int, elapsed: float, types: list<string>, schedule: list<array{kind: string, at: float, type_id?: int, type?: string|null}>, hint: string|null, letters: list<array{answer_id: int, mask: string}>, choosable: list<int>, choices: list<array<string, mixed>>|null, points: array<string, float>}
     */
    public function assists(Round $round, User $user, Track $track, float $elapsed, array $foundAnswerIds): array
    {
        $level = $this->playerLevel($round, $user);
        $schedule = $this->schedule($level, $round, $track);
        $shownTypeIds = $this->shownLetterTypeIds($schedule, $elapsed);
        $openedIds = $this->openedChoiceIds($round->id, $user->id, $track->id);

        $letters = $this->remainingAnswers($round, $track, $foundAnswerIds)
            ->filter(fn (TrackAnswer $answer) => in_array((int) $answer->answer_type_id, $shownTypeIds, true)
                && ! in_array($answer->id, $openedIds, true))
            ->map(fn (TrackAnswer $answer) => ['answer_id' => $answer->id, 'mask' => $this->firstLetters((string) $answer->value)])
            ->values()
            ->all();

        $hintStep = collect($schedule)->firstWhere('kind', 'hint');

        return [
            'level' => $level->value,
            'elapsed' => round($elapsed, 2),
            'types' => array_map(fn (int $typeId) => (string) $this->assistedTypes->name($typeId), $this->assistedTypes->forRound($round)),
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
     * The hint only exists on tracks that have one; first letters only for the room's assisted answer types
     * the track has an answer of.
     *
     * @return list<array{kind: string, at: float, type_id?: int, type?: string|null}>
     */
    private function schedule(PlayerLevel $level, Round $round, Track $track): array
    {
        $duration = (int) $round->room->track_duration;
        $assistedTypeIds = $this->assistedTypes->forRound($round);
        $trackTypeIds = $this->guessableAnswers($round, $track)->map(fn (TrackAnswer $answer) => (int) $answer->answer_type_id)->all();

        $steps = $track->hint ? [['kind' => 'hint', 'at' => $level->assistAt('hint')]] : [];

        foreach (self::LETTER_KINDS as $index => $kind) {
            $typeId = $assistedTypeIds[$index] ?? null;

            if ($typeId !== null && in_array($typeId, $trackTypeIds, true)) {
                $steps[] = ['kind' => $kind, 'at' => $level->assistAt($kind), 'type_id' => $typeId, 'type' => $this->assistedTypes->name($typeId)];
            }
        }

        return collect($steps)
            ->reject(fn (array $step) => $step['at'] === null)
            ->map(fn (array $step) => [...$step, 'at' => round($step['at'] * $duration, 2)])
            ->sortBy('at')
            ->values()
            ->all();
    }

    /**
     * Answer types whose first letters have shown by this time.
     *
     * @param  list<array{kind: string, at: float, type_id?: int}>  $schedule
     * @return list<int>
     */
    private function shownLetterTypeIds(array $schedule, float $elapsed): array
    {
        return collect($schedule)
            ->filter(fn (array $step) => $step['at'] <= $elapsed && isset($step['type_id']))
            ->map(fn (array $step) => $step['type_id'])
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

        $shownTypeIds = $this->shownLetterTypeIds($this->schedule($level, $round, $track), $elapsed);
        $triedIds = $this->triedAnswerIds($round->id, $user->id, $track->id);

        return $this->remainingAnswers($round, $track, $foundAnswerIds)
            ->reject(fn (TrackAnswer $answer) => in_array((int) $answer->answer_type_id, $shownTypeIds, true)
                || in_array($answer->id, $openedIds, true)
                || in_array($answer->id, $triedIds, true)
                || count($this->decoyPool($round, $track, $answer)) < $this->optionsCount() - 1)
            ->values();
    }

    /**
     * @param  list<int>  $foundAnswerIds
     * @return Collection<int, TrackAnswer>
     */
    private function remainingAnswers(Round $round, Track $track, array $foundAnswerIds): Collection
    {
        return $this->guessableAnswers($round, $track)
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
     * The track's answers that may get an assist: worth points, and of an answer type the room chose.
     *
     * @return Collection<int, TrackAnswer>
     */
    private function guessableAnswers(Round $round, Track $track): Collection
    {
        return $this->guessable["{$round->id}:{$track->id}"] ??= $this->trackAnswers->answersForTrack($track)
            ->filter(fn (TrackAnswer $answer) => (float) $answer->score > 0
                && in_array((int) $answer->answer_type_id, $this->assistedTypes->forRound($round), true))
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
     * A movie found on several tracks, or written several ways ("Le Roi Lion", "le roi lion (1994)"), is one option:
     * values are told apart as the answer check reads them. An option the check would accept for this answer
     * (one of its aliases, a typo away from it) is no wrong option, so it is left out.
     *
     * @return list<string>
     */
    private function decoyPool(Round $round, Track $track, TrackAnswer $answer): array
    {
        $values = Cache::remember(
            "round:{$round->id}:track:{$track->id}:decoys:v2:{$answer->answer_type_id}",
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
                    ->unique(fn (string $value) => $this->optionKey($value))
                    ->values()
                    ->all();
            },
        );

        return array_values(array_filter($values, fn (string $value) => ! $this->wouldBeAccepted($value, $answer)));
    }

    /**
     * How the answer check reads an option: accents, punctuation, parentheses and articles aside.
     */
    private function optionKey(string $value): string
    {
        $key = sanitizeString($value);

        return $key !== '' ? $key : mb_strtolower($value);
    }

    /**
     * The option, typed in the answer field, would find this answer.
     */
    private function wouldBeAccepted(string $option, TrackAnswer $answer): bool
    {
        $sanitized = sanitizeString($option);

        return $this->answerMatcher->evaluate($sanitized, $this->answerMatcher->words($sanitized), $answer)['complete'];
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
