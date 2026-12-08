<?php

namespace App\Services\Rooms;

use App\Models\Room;
use App\Models\Round;
use App\Services\RoomPresenceService;

/**
 * Live snapshot of several homepage room cards in one database query and one Redis round-trip.
 */
class RoomPublicStateService
{
    public function __construct(private RoomPresenceService $presence) {}

    /**
     * @param  list<int>  $roomIds
     * @return list<array{roomId: int, memberCount: int, currentTrackIndex: int, tracksByRound: int, isPlaying: bool}>
     */
    public function forRooms(array $roomIds): array
    {
        $rooms = Room::query()->whereKey($roomIds)->get(['id', 'tracks_by_round', 'is_playing']);

        if ($rooms->isEmpty()) {
            return [];
        }

        $memberCounts = $this->presence->getMemberCountsForRooms($rooms);
        $currentTracks = Round::query()
            ->whereIn('room_id', $rooms->modelKeys())
            ->whereNull('finished_at')
            ->where('is_playing', true)
            ->latest()
            ->get(['room_id', 'current', 'created_at'])
            ->unique('room_id')
            ->mapWithKeys(fn (Round $round) => [$round->room_id => (int) ($round->current ?? 0)]);

        return $rooms->map(fn (Room $room) => [
            'roomId' => $room->id,
            'memberCount' => $memberCounts[$room->id] ?? 0,
            'currentTrackIndex' => $currentTracks[$room->id] ?? 0,
            'tracksByRound' => (int) $room->tracks_by_round,
            'isPlaying' => (bool) $room->is_playing,
        ])->values()->all();
    }
}
