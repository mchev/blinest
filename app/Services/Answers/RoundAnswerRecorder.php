<?php

namespace App\Services\Answers;

use App\Enums\AnswerMode;
use App\Events\NewScore;
use App\Events\UserHasFoundAllTheAnswers;
use App\Models\Round;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use App\Services\RoundPlayerLevelService;
use App\Services\RoundScoreService;

/**
 * Scores a good answer and records it for the round.
 *
 * Bonuses: +0.5 for the first three players to find the answer, +0.5 within the first 18 % of the track.
 * With player levels, an answer found with an assist gets a share of its points and no bonus, and the raw
 * score (answers found alone only) is kept apart for the ELO and the room rankings.
 */
class RoundAnswerRecorder
{
    public const SPEED_BONUS_SHARE = 0.18;

    private const BONUS = 0.5;

    private const BONUS_ORDER_LIMIT = 3;

    public function __construct(
        private RoundScoreService $scores,
        private RoundPlayerLevelService $levels,
    ) {}

    /**
     * @return array{id: int, order: int, speedBonus: bool, name: string|null, value: string|null, points: float, mode: string|null}|null null when the player had already found it
     */
    public function record(Round $round, User $user, Track $track, TrackAnswer $answer, float $time, bool $fromChoices = false): ?array
    {
        $duration = (int) $round->room->track_duration;
        $order = $this->scores->countPlayersWhoFoundAnswer($round->id, $track->id, $answer->id, $user->id) + 1;
        $mode = $round->has_player_levels ? $this->levels->answerMode($round, $user, $track, $answer, $time, $fromChoices) : null;

        $bonusesAllowed = (float) $answer->score > 0 && ($mode?->earnsBonuses() ?? true);
        $speedBonus = $bonusesAllowed && $time < $duration * self::SPEED_BONUS_SHARE;
        $score = (float) $answer->score
            + ($bonusesAllowed && $order <= self::BONUS_ORDER_LIMIT ? self::BONUS : 0)
            + ($speedBonus ? self::BONUS : 0);

        $points = $mode === null ? $score : round($score * $mode->pointsShare(), 2);
        $aided = $mode !== null && $mode !== AnswerMode::Unaided;
        $rawScore = $mode === null ? null : ($aided ? 0.0 : $score);

        // Atomic: false when the answer was already recorded for this player.
        if (! $this->scores->recordTrackDetails($round->id, $user->id, $track->id, $time, null, $points, $answer->id, $rawScore, $aided)) {
            return null;
        }

        $this->scores->addScore($round->id, $user->id, $points);

        if ($rawScore !== null) {
            $this->scores->addRawScore($round->id, $user->id, $rawScore);
        }

        return [
            'id' => $answer->id,
            'order' => $order,
            'speedBonus' => $speedBonus,
            'name' => $answer->type?->name,
            'value' => $answer->value,
            'points' => $points,
            'mode' => $mode?->value,
        ];
    }

    /**
     * Tells the room about the player's new answers.
     *
     * @param  list<array<string, mixed>>  $answers  as returned by record()
     */
    public function announce(Round $round, User $user, Track $track, array $answers, float $time, int $trackAnswersCount): void
    {
        if ($answers === []) {
            return;
        }

        broadcast(new NewScore([
            'room_id' => $round->room->id,
            'user_id' => $user->id,
            'track_id' => $track->id,
            'answers' => array_map(fn (array $answer) => [
                'id' => $answer['id'],
                'order' => $answer['order'],
                'speedBonus' => $answer['speedBonus'],
                'name' => $answer['name'],
                'value' => $answer['value'],
            ], $answers),
            'total' => $this->scores->getUserScore($round->id, $user->id),
            'time' => $time,
        ]));

        if ($this->scores->countFoundAnswersForUser($round->id, $user->id, $track->id) === $trackAnswersCount) {
            broadcast(new UserHasFoundAllTheAnswers($round->room, [
                'name' => $user->name,
                'id' => $user->id,
                'photo' => $user->photo,
                'time' => $time,
            ]));
        }
    }
}
