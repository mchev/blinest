<?php

namespace App\Services\Playlists;

use App\Jobs\SendDiscordNotification;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use App\Services\Tracks\TrackTitleCleaner;
use App\Services\TrackSuggestions\PlaylistTrackIndex;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class PlaylistTrackService
{
    private const ARTIST_ANSWER_TYPE = 1;

    private const TITLE_ANSWER_TYPE = 2;

    public function __construct(
        private TrackTitleCleaner $titleCleaner,
        private PlaylistTrackIndex $trackIndex,
    ) {}

    /**
     * Adds (or refreshes) a provider track in a playlist with its artist and title answers.
     *
     * @param  array{provider: string, provider_id: string, provider_url: string, preview_url: string, artwork_url: string, artist_name: string, track_name: string}  $data
     * @param  User|null  $addedBy  null for automatic additions
     * @param  int|null  $creditedUserId  owner of an automatic addition (the suggesting player); defaults to the playlist owner
     * @param  string|null  $announcement  Discord message for public rooms; defaults to "added by {user}"
     */
    public function add(Playlist $playlist, array $data, ?User $addedBy, ?string $announcement = null, ?int $creditedUserId = null): Track
    {
        $artist = trim($data['artist_name']);
        $title = $this->titleCleaner->clean($data['track_name']);

        $track = DB::transaction(function () use ($playlist, $data, $addedBy, $artist, $title, $creditedUserId) {
            $track = $playlist->tracks()->firstOrNew([
                'provider' => $data['provider'],
                'provider_id' => $data['provider_id'],
            ]);

            $track->fill([
                'provider_url' => $data['provider_url'],
                'preview_url' => $data['preview_url'],
                'artwork_url' => $data['artwork_url'],
            ]);

            if (! $track->exists) {
                $track->user_id = $addedBy->id ?? $creditedUserId ?? $playlist->user_id;
            }

            $track->save();

            $track->answers()->updateOrCreate(['answer_type_id' => self::ARTIST_ANSWER_TYPE], ['value' => $artist]);
            $track->answers()->updateOrCreate(['answer_type_id' => self::TITLE_ANSWER_TYPE], ['value' => $title]);

            return $track;
        });

        $this->announce($playlist, $announcement ?? 'Le titre '.$title.' de '.$artist.' a été ajouté par '.($addedBy->name ?? 'Blinest').'.');
        $this->forgetCaches($playlist);

        return $track;
    }

    public function forgetCaches(Playlist $playlist): void
    {
        Cache::forget('playlist_total_tracks_'.$playlist->id);
        Cache::forget('playlist_difficulties_'.$playlist->id);
        $this->trackIndex->forget($playlist->id);

        foreach ($playlist->rooms()->pluck('rooms.id') as $roomId) {
            Cache::forget("room_{$roomId}_tracks_count");
        }
    }

    private function announce(Playlist $playlist, string $message): void
    {
        foreach ($playlist->rooms()->isPublic()->get() as $room) {
            if ($room->discord_webhook_url) {
                SendDiscordNotification::dispatch($room, $message, 'success');
            }
        }
    }
}
