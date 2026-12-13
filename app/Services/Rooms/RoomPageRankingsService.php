<?php

namespace App\Services\Rooms;

use App\Models\Room;
use App\Models\User;

/**
 * The leaderboards shown on a room page: this week and all time, in this room,
 * plus this week per level in a room with player levels.
 */
class RoomPageRankingsService
{
    private const TOP = 10;

    public function __construct(private RoomLeaderboardService $roomLeaderboards) {}

    /**
     * @return array<string, array{entries: list<array{rank: int, user: array{id: int, name: string, photo: string|null}|null, total: float}>, me: array{rank: int|null, total: float}|null}>
     */
    public function forRoom(Room $room, ?User $user): array
    {
        $leaderboards = $this->roomLeaderboards->leaderboardsForRoom($room);
        $snapshot = $user ? $this->roomLeaderboards->userSnapshot($room, $user, $leaderboards) : null;

        return [
            'week' => $this->roomBoard($leaderboards['week'], $snapshot['week'] ?? null),
            'room' => $this->roomBoard($leaderboards['lifetime'], $snapshot['lifetime'] ?? null),
            // Rooms with player levels: this week's game points, one board per level played
            'levels' => collect($leaderboards['levels'] ?? [])
                ->map(fn (array $leaderboard, int $level) => $this->roomBoard($leaderboard, $snapshot['levels'][$level] ?? null))
                ->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $leaderboard
     * @param  array<string, mixed>|null  $mine
     * @return array{entries: list<array<string, mixed>>, me: array{rank: int|null, total: float}|null}
     */
    private function roomBoard(array $leaderboard, ?array $mine): array
    {
        return [
            'entries' => array_map(fn (array $entry) => [
                'rank' => (int) $entry['rank'],
                'user' => $this->user($entry['user'] ?? null),
                'total' => (float) $entry['total'],
            ], array_slice($leaderboard, 0, self::TOP)),
            'me' => $mine ? ['rank' => $mine['rank'] ?? null, 'total' => (float) $mine['total']] : null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $user
     * @return array{id: int, name: string, photo: string|null}|null
     */
    private function user(?array $user): ?array
    {
        return $user ? ['id' => (int) $user['id'], 'name' => (string) $user['name'], 'photo' => $user['photo'] ?? null] : null;
    }
}
