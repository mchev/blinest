<?php

namespace App\Jobs;

use App\Models\Round;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Adds a finished round to each played track's find statistics and refreshes the automatic difficulty.
 *
 * A player "finds" a track when they gave at least one good answer on it without assist. Only players with a standing
 * (at least one good answer in the round) are counted, so the find rate is relative to active players.
 */
class RecordRoundTrackStats implements ShouldQueue
{
    use Queueable;

    private const MIN_PLAYERS = 3;

    public function __construct(public int $roundId) {}

    public function handle(): void
    {
        if (! Cache::add("round_{$this->roundId}_track_stats_recorded", true, now()->addDays(2))) {
            return;
        }

        $round = Round::query()->find($this->roundId);

        if ($round === null) {
            return;
        }

        $standings = DB::table('round_standings')->where('round_id', $round->id)->pluck('tracks_history');
        $players = $standings->count();

        if ($players < self::MIN_PLAYERS) {
            return;
        }

        $playedTrackIds = array_map('intval', array_slice(json_decode((string) $round->getRawOriginal('tracks'), true) ?: [], 0, (int) $round->current));

        if ($playedTrackIds === []) {
            return;
        }

        $finds = array_fill_keys($playedTrackIds, 0);

        foreach ($standings as $history) {
            $foundTrackIds = $this->trackIdsFoundAlone(json_decode((string) $history, true) ?: []);

            foreach ($foundTrackIds as $trackId) {
                if (isset($finds[$trackId])) {
                    $finds[$trackId]++;
                }
            }
        }

        $this->persist($finds, $players);
    }

    /**
     * Tracks the player gave a good answer on without any assist. The history also lists the tracks
     * merely listened to (no answer), and answers found after an assist (rounds with player levels).
     *
     * @param  list<array<string, mixed>>  $history
     * @return list<int>
     */
    private function trackIdsFoundAlone(array $history): array
    {
        return collect($history)
            ->filter(fn ($entry) => is_array($entry) && isset($entry['track_id'], $entry['answer_id']) && empty($entry['aided']))
            ->map(fn (array $entry) => (int) $entry['track_id'])
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $finds  track id => players who found it
     */
    private function persist(array $finds, int $players): void
    {
        $trackIds = array_keys($finds);
        $cases = implode(' ', array_fill(0, count($finds), 'WHEN ? THEN ?'));
        $caseBindings = [];

        foreach ($finds as $trackId => $found) {
            array_push($caseBindings, $trackId, $found);
        }

        $placeholders = implode(',', array_fill(0, count($trackIds), '?'));

        DB::update(
            "UPDATE tracks SET stat_players = stat_players + ?, stat_finds = stat_finds + (CASE id {$cases} ELSE 0 END) WHERE id IN ({$placeholders})",
            [$players, ...$caseBindings, ...$trackIds],
        );

        [$easy, $medium, $difficult] = array_values(config('track_suggestions.quality.difficulty_find_rates'));

        DB::update(
            "UPDATE tracks SET dificulty = CASE
                WHEN stat_finds >= stat_players * ? THEN 0
                WHEN stat_finds >= stat_players * ? THEN 1
                WHEN stat_finds >= stat_players * ? THEN 2
                ELSE 3 END
            WHERE id IN ({$placeholders}) AND difficulty_manual = 0 AND stat_players >= ?",
            [$easy, $medium, $difficult, ...$trackIds, config('track_suggestions.quality.min_players_for_stats')],
        );
    }
}
