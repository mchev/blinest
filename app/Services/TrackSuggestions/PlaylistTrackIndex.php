<?php

namespace App\Services\TrackSuggestions;

use App\Models\Playlist;
use App\Models\Room;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Cached view of what a playlist already contains, used to detect duplicates without reloading thousands of answers.
 */
class PlaylistTrackIndex
{
    private const CACHE_SECONDS = 3600;

    private const ARTIST_ANSWER_TYPE = '1';

    private const TITLE_ANSWER_TYPE = '2';

    /**
     * A playlist is "artist/title" when at most this share of its tracks use other answer types (film, series...).
     */
    private const CUSTOM_ANSWERS_TOLERANCE = 0.05;

    public function __construct(private TrackMatcher $matcher) {}

    /**
     * @return array{provider_keys: array<string, true>, match_keys: array<string, true>, tracks_count: int, uses_artist_title_answers: bool}
     */
    public function forPlaylist(int $playlistId): array
    {
        return Cache::remember($this->cacheKey($playlistId), self::CACHE_SECONDS, fn () => $this->build($playlistId));
    }

    public function forget(int $playlistId): void
    {
        Cache::forget($this->cacheKey($playlistId));
    }

    /**
     * Whether the song is already in one of the room's playlists (same provider id, or same artist and title).
     */
    public function roomContains(Room $room, string $provider, string $providerId, ?string $matchKey): bool
    {
        foreach ($this->roomPlaylistIds($room) as $playlistId) {
            $index = $this->forPlaylist($playlistId);

            if (isset($index['provider_keys'][$provider.':'.$providerId])
                || ($matchKey !== null && isset($index['match_keys'][$matchKey]))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<int>
     */
    public function roomPlaylistIds(Room $room): array
    {
        return Cache::remember(
            "room_{$room->id}_playlist_ids",
            300,
            fn () => DB::table('playlist_room')->where('room_id', $room->id)->orderBy('playlist_id')->pluck('playlist_id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    /**
     * The playlist suggestions of this room go to, when it is unambiguous.
     */
    public function targetPlaylistId(Room $room): ?int
    {
        $playlistIds = $this->roomPlaylistIds($room);

        return count($playlistIds) === 1 ? $playlistIds[0] : null;
    }

    public function usesArtistTitleAnswers(Playlist|int $playlist): bool
    {
        return $this->forPlaylist($playlist instanceof Playlist ? $playlist->id : $playlist)['uses_artist_title_answers'];
    }

    /**
     * @return array{provider_keys: array<string, true>, match_keys: array<string, true>, tracks_count: int, uses_artist_title_answers: bool}
     */
    private function build(int $playlistId): array
    {
        $providerKeys = [];
        $answers = [];

        DB::table('tracks')
            ->where('playlist_id', $playlistId)
            ->select(['id', 'provider', 'provider_id'])
            ->orderBy('id')
            ->chunk(2000, function ($tracks) use (&$providerKeys, &$answers) {
                foreach ($tracks as $track) {
                    $providerKeys[$track->provider.':'.$track->provider_id] = true;
                }

                DB::table('track_answers')
                    ->whereIn('track_id', $tracks->pluck('id'))
                    ->whereIn('answer_type_id', [self::ARTIST_ANSWER_TYPE, self::TITLE_ANSWER_TYPE])
                    ->select(['track_id', 'answer_type_id', 'value'])
                    ->get()
                    ->each(function ($answer) use (&$answers) {
                        $answers[$answer->track_id][(string) $answer->answer_type_id] = (string) $answer->value;
                    });
            });

        $matchKeys = [];

        foreach ($answers as $trackAnswers) {
            if (isset($trackAnswers[self::ARTIST_ANSWER_TYPE], $trackAnswers[self::TITLE_ANSWER_TYPE])) {
                $matchKeys[$this->matcher->matchKey($trackAnswers[self::ARTIST_ANSWER_TYPE], $trackAnswers[self::TITLE_ANSWER_TYPE])] = true;
            }
        }

        $tracksCount = count($providerKeys);
        $tracksWithCustomAnswers = DB::table('track_answers')
            ->join('tracks', 'tracks.id', '=', 'track_answers.track_id')
            ->where('tracks.playlist_id', $playlistId)
            ->whereNotIn('track_answers.answer_type_id', [self::ARTIST_ANSWER_TYPE, self::TITLE_ANSWER_TYPE])
            ->distinct()
            ->count('track_answers.track_id');

        return [
            'provider_keys' => $providerKeys,
            'match_keys' => $matchKeys,
            'tracks_count' => $tracksCount,
            'uses_artist_title_answers' => $tracksCount === 0
                || $tracksWithCustomAnswers / $tracksCount <= self::CUSTOM_ANSWERS_TOLERANCE,
        ];
    }

    private function cacheKey(int $playlistId): string
    {
        return "playlist_{$playlistId}_track_index_v1";
    }
}
