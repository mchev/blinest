<?php

namespace App\Services;

use App\Models\AnswerType;
use App\Models\Room;
use App\Models\Round;
use App\Models\TrackAnswer;
use Illuminate\Support\Facades\Cache;

/**
 * Rooms with player levels: the answer types that get the assists (first letters, multiple choice).
 * The room chooses one or two, main one first: the main answer gets its letters first, and it is the only one
 * to get them at the Hard level. Without a choice, the artist then the title.
 */
class AssistedAnswerTypes
{
    public const MAX = 2;

    private const DEFAULT_NAMES = ['Artist', 'Title'];

    private const NAMES_CACHE_KEY = 'answer_types:names';

    /** @var array<int, string>|null answer type names by id, read once per request */
    private ?array $names = null;

    /**
     * The answer types with assists in a round, main one first.
     *
     * @return list<int>
     */
    public function forRound(Round $round): array
    {
        return $this->resolve($round->player_level_answer_types);
    }

    /**
     * The room's choice, main one first. Answer types removed since are left out; with none left, the default.
     *
     * @param  array<int, mixed>|null  $chosen
     * @return list<int>
     */
    public function resolve(?array $chosen): array
    {
        $names = $this->names();

        $ids = collect($chosen ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => isset($names[$id]))
            ->unique()
            ->take(self::MAX)
            ->values()
            ->all();

        return $ids !== [] ? $ids : $this->defaults();
    }

    public function name(int $answerTypeId): ?string
    {
        return $this->names()[$answerTypeId] ?? null;
    }

    /**
     * The answer types the room's tracks have answers of (worth points), the most common first,
     * with the number of tracks that have one. Read for the room options form only.
     *
     * @return list<array{id: int, name: string, tracks: int}>
     */
    public function availableInRoom(Room $room): array
    {
        return Cache::remember(self::roomCacheKey($room->id), 600, fn (): array => TrackAnswer::query()
            ->whereIn('track_id', $room->tracks()->select('id'))
            ->where('score', '>', 0)
            ->selectRaw('answer_type_id, count(distinct track_id) as tracks')
            ->groupBy('answer_type_id')
            ->orderByDesc('tracks')
            ->get()
            ->map(fn (TrackAnswer $row) => [
                'id' => (int) $row->answer_type_id,
                'name' => (string) $this->name((int) $row->answer_type_id),
                'tracks' => (int) $row->getAttribute('tracks'),
            ])
            ->filter(fn (array $type) => $type['name'] !== '')
            ->values()
            ->all());
    }

    /**
     * The room's playlists changed: so may the answer types it offers.
     */
    public static function forgetRoom(int $roomId): void
    {
        Cache::forget(self::roomCacheKey($roomId));
    }

    private static function roomCacheKey(int $roomId): string
    {
        return "room:{$roomId}:answer_types";
    }

    public static function forgetNames(): void
    {
        Cache::forget(self::NAMES_CACHE_KEY);
    }

    /**
     * @return list<int>
     */
    private function defaults(): array
    {
        $ids = array_flip($this->names());

        return array_values(array_filter(array_map(fn (string $name) => $ids[$name] ?? null, self::DEFAULT_NAMES)));
    }

    /**
     * @return array<int, string>
     */
    private function names(): array
    {
        return $this->names ??= Cache::remember(
            self::NAMES_CACHE_KEY,
            86400,
            fn (): array => AnswerType::query()->pluck('name', 'id')->mapWithKeys(fn ($name, $id) => [(int) $id => (string) $name])->all(),
        );
    }
}
