<?php

namespace App\Services\Challenges;

use App\Enums\ChallengeType;
use App\Jobs\UpdateUserLevel;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DuelService
{
    public const XP_WIN = 30;

    public const XP_DRAW = 15;

    public const XP_LOSS = 5;

    public const OUTCOME_WIN = 'win';

    public const OUTCOME_LOSS = 'loss';

    public const OUTCOME_DRAW = 'draw';

    private const LIFETIME_DAYS = 7;

    public function __construct(private ChallengeQuestionBuilder $questionBuilder) {}

    public function create(User $creator, ?User $opponent = null): Challenge
    {
        return Challenge::query()->create([
            'type' => ChallengeType::Duel,
            'creator_id' => $creator->id,
            'opponent_id' => $opponent?->id,
            'questions' => $this->questionBuilder->build(),
            'expires_at' => now()->addDays(self::LIFETIME_DAYS),
        ]);
    }

    /**
     * The first other player to open the link becomes the opponent.
     */
    public function claim(Challenge $duel, User $user): void
    {
        Challenge::query()
            ->whereKey($duel->id)
            ->whereNull('opponent_id')
            ->where('creator_id', '!=', $user->id)
            ->update(['opponent_id' => $user->id]);

        $duel->refresh();

        abort_unless($duel->involves($user), 403, __('This duel is already full.'));
    }

    /**
     * Once both players finished, decide the outcome and award XP (once).
     */
    public function resolve(Challenge $duel): void
    {
        $players = DB::transaction(function () use ($duel): array {
            $lockedDuel = Challenge::query()->lockForUpdate()->findOrFail($duel->id);

            $attempts = $lockedDuel->attempts()->whereNotNull('finished_at')->with('user')->get();

            if ($lockedDuel->resolved_at !== null || $attempts->count() < 2) {
                return [];
            }

            [$first, $second] = [$attempts[0], $attempts[1]];
            $this->settle($first, $second);
            $this->settle($second, $first);

            $lockedDuel->update(['resolved_at' => now()]);
            $duel->setRawAttributes($lockedDuel->getAttributes(), true);

            return [$first->user, $second->user];
        });

        foreach ($players as $player) {
            UpdateUserLevel::dispatch($player, 'score');
        }
    }

    /**
     * @return array{wins: int, losses: int, draws: int}
     */
    public function recordFor(User $user): array
    {
        $counts = ChallengeAttempt::query()
            ->where('user_id', $user->id)
            ->whereNotNull('outcome')
            ->selectRaw('outcome, count(*) as total')
            ->groupBy('outcome')
            ->pluck('total', 'outcome');

        return [
            'wins' => (int) $counts->get(self::OUTCOME_WIN, 0),
            'losses' => (int) $counts->get(self::OUTCOME_LOSS, 0),
            'draws' => (int) $counts->get(self::OUTCOME_DRAW, 0),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function recentFor(User $user, int $limit = 8): Collection
    {
        return Challenge::query()
            ->where('type', ChallengeType::Duel)
            ->where(fn ($query) => $query->where('creator_id', $user->id)->orWhere('opponent_id', $user->id))
            ->with(['creator:id,name,photo_path', 'opponent:id,name,photo_path', 'attempts'])
            ->latest()
            ->limit($limit)
            ->get()
            ->map(fn (Challenge $duel): array => $this->present($duel, $user));
    }

    /**
     * Duel summary from the point of view of the viewer.
     *
     * @return array{code: string, url: string, status: string, is_creator: bool, expires_at: string|null, me: array<string, mixed>|null, rival: array<string, mixed>|null, created_at: string|null}
     */
    public function present(Challenge $duel, ?User $viewer): array
    {
        $duel->loadMissing(['creator:id,name,photo_path', 'opponent:id,name,photo_path', 'attempts']);

        $isOpponentViewer = $viewer !== null && $duel->opponent_id === $viewer->id;
        $me = $isOpponentViewer ? $duel->opponent : ($viewer !== null && $duel->creator_id === $viewer->id ? $duel->creator : null);
        $rival = $isOpponentViewer ? $duel->creator : ($me !== null ? $duel->opponent : $duel->creator);

        $myAttempt = $me ? $duel->attempts->firstWhere('user_id', $me->id) : null;
        $rivalAttempt = $rival ? $duel->attempts->firstWhere('user_id', $rival->id) : null;

        return [
            'code' => $duel->code,
            'url' => route('duels.show', $duel),
            'status' => $this->statusFor($duel, $myAttempt),
            'is_creator' => $viewer !== null && $duel->creator_id === $viewer->id,
            'expires_at' => $duel->expires_at?->toIso8601String(),
            'created_at' => $duel->created_at?->toIso8601String(),
            'me' => $me ? $this->playerSummary($me, $myAttempt) : null,
            'rival' => $rival ? $this->playerSummary($rival, $rivalAttempt) : null,
        ];
    }

    private function statusFor(Challenge $duel, ?ChallengeAttempt $myAttempt): string
    {
        if ($duel->resolved_at !== null && $myAttempt?->outcome !== null) {
            return $myAttempt->outcome;
        }

        if ($duel->isExpired()) {
            return 'expired';
        }

        if ($myAttempt?->isFinished()) {
            return $duel->opponent_id === null ? 'waiting_join' : 'waiting_rival';
        }

        return 'your_turn';
    }

    /**
     * @return array{id: int, name: string, photo: string|null, finished: bool, score: int|null, correct_count: int|null}
     */
    private function playerSummary(User $player, ?ChallengeAttempt $attempt): array
    {
        $isFinished = $attempt?->isFinished() ?? false;

        return [
            'id' => $player->id,
            'name' => $player->name,
            'photo' => $player->photo,
            'finished' => $isFinished,
            'score' => $isFinished ? $attempt->score : null,
            'correct_count' => $isFinished ? $attempt->correct_count : null,
        ];
    }

    private function settle(ChallengeAttempt $attempt, ChallengeAttempt $rivalAttempt): void
    {
        $outcome = match ($attempt->score <=> $rivalAttempt->score) {
            1 => self::OUTCOME_WIN,
            -1 => self::OUTCOME_LOSS,
            default => self::OUTCOME_DRAW,
        };

        $attempt->update([
            'outcome' => $outcome,
            'xp_awarded' => match ($outcome) {
                self::OUTCOME_WIN => self::XP_WIN,
                self::OUTCOME_DRAW => self::XP_DRAW,
                default => self::XP_LOSS,
            },
        ]);
    }
}
