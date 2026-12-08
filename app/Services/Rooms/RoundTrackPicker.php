<?php

namespace App\Services\Rooms;

use App\Models\Room;
use Illuminate\Support\Facades\Cache;

/**
 * Picks the tracks of a new round using a "shuffle bag" per room.
 *
 * Every track of the room is played once before any track is played again,
 * a track is never repeated within a round, and when a new cycle starts the
 * tracks of the previous round are drawn last so they never come back
 * immediately. Tracks added to or removed from the room's playlists are
 * picked up automatically since the bag is diffed against the live track list.
 */
class RoundTrackPicker
{
    private const CACHE_TTL_DAYS = 30;

    /**
     * @return list<int>
     */
    public function pick(Room $room): array
    {
        $limit = max(1, (int) $room->tracks_by_round);
        $trackIds = $room->tracks()->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($trackIds === []) {
            return [];
        }

        $state = Cache::get($this->cacheKey($room), ['played' => [], 'last' => []]);

        $unplayed = $this->order(array_diff($trackIds, $state['played']), $room->is_random);

        if (count($unplayed) >= $limit) {
            $picked = array_slice($unplayed, 0, $limit);
            $played = array_values(array_intersect($trackIds, [...$state['played'], ...$picked]));
        } else {
            $refill = array_diff($trackIds, $unplayed);
            $notInLastRound = $this->order(array_diff($refill, $state['last']), $room->is_random);
            $inLastRound = $this->order(array_intersect($refill, $state['last']), $room->is_random);

            $picked = array_slice([...$unplayed, ...$notInLastRound, ...$inLastRound], 0, $limit);
            $played = $picked;
        }

        Cache::put($this->cacheKey($room), [
            'played' => $played,
            'last' => $picked,
        ], now()->addDays(self::CACHE_TTL_DAYS));

        return $picked;
    }

    /**
     * @param  array<int, int>  $trackIds
     * @return list<int>
     */
    private function order(array $trackIds, bool $isRandom): array
    {
        $trackIds = array_values($trackIds);

        if ($isRandom) {
            shuffle($trackIds);
        }

        return $trackIds;
    }

    private function cacheKey(Room $room): string
    {
        return "room_{$room->id}_track_bag";
    }
}
