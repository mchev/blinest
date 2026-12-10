<?php

namespace Database\Seeders;

use App\Models\AnswerType;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\Track;
use App\Models\User;
use App\Services\MusicProviders\DeezerService;
use App\Services\Tracks\TrackTitleCleaner;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Http;

/**
 * A ready-to-play room with real Deezer previews, to test the game locally:
 * `php artisan db:seed --class=LocalDeezerRoomSeeder`. Running it again refreshes the tracks.
 */
class LocalDeezerRoomSeeder extends Seeder
{
    public const ROOM_NAME = 'Test Deezer';

    public const PLAYLIST_NAME = 'Test Deezer — Top 100';

    private const CHART_URL = 'https://api.deezer.com/chart/0/tracks';

    private const ARTIST_ANSWER_TYPE_ID = 1;

    private const TITLE_ANSWER_TYPE_ID = 2;

    public function run(DeezerService $deezer, TrackTitleCleaner $titleCleaner): void
    {
        if (app()->isProduction()) {
            $this->command?->error('This seeder is for local testing only.');

            return;
        }

        // Imports use answer types 1 (Artist) and 2 (Title).
        if (AnswerType::query()->doesntExist()) {
            $this->call(AnswerTypesSeeder::class);
        }

        $chartTracks = $this->fetchPlayableChartTracks();

        if ($chartTracks === []) {
            $this->command?->error('No playable track returned by Deezer.');

            return;
        }

        $moderators = User::query()->where('is_guest', false)->orderBy('id')->get();
        $owner = $moderators->first() ?? User::factory()->create();

        $playlist = Playlist::query()->firstOrCreate(
            ['name' => self::PLAYLIST_NAME, 'user_id' => $owner->id],
            ['is_public' => true],
        );
        $playlist->moderators()->syncWithoutDetaching($moderators->pluck('id'));

        foreach ($chartTracks as $chartTrack) {
            $this->importTrack($playlist, $owner, $deezer->formatTrack($chartTrack, forStorage: true), $titleCleaner);
        }

        $room = Room::withTrashed()->firstOrNew(['name' => self::ROOM_NAME]);
        $room->fill([
            'user_id' => $room->user_id ?? $owner->id,
            'category_id' => $room->category_id ?? Category::query()->value('id') ?? Category::create(['name' => 'Divers'])->id,
            'description' => 'Salon local avec de vrais extraits Deezer.',
            'password' => null,
            'is_public' => true,
            'is_featured' => false,
            'is_autostart' => true,
            'is_random' => true,
            'is_playing' => false,
            'tracks_by_round' => 10,
            'track_duration' => 30,
            'pause_between_tracks' => 5,
            'pause_between_rounds' => 10,
            'deleted_at' => null,
        ])->save();

        $room->playlists()->syncWithoutDetaching([$playlist->id]);
        $room->moderators()->syncWithoutDetaching($moderators->pluck('id'));

        $this->command?->info(sprintf(
            'Room "%s" (id %d, /%s) ready with %d Deezer tracks.',
            $room->name,
            $room->id,
            $room->slug,
            $playlist->tracks()->count(),
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchPlayableChartTracks(): array
    {
        $response = Http::retry(2, 300, throw: false)->timeout(10)->get(self::CHART_URL, ['limit' => 100]);

        if (! $response->successful()) {
            return [];
        }

        return collect($response->json('data', []))
            ->filter(fn (array $track): bool => ($track['readable'] ?? true) && filled($track['preview'] ?? null))
            ->values()
            ->all();
    }

    private function importTrack(Playlist $playlist, User $owner, object $formattedTrack, TrackTitleCleaner $titleCleaner): void
    {
        $track = Track::query()->firstOrCreate(
            [
                'playlist_id' => $playlist->id,
                'provider' => $formattedTrack->provider,
                'provider_id' => $formattedTrack->provider_id,
            ],
            [
                'user_id' => $owner->id,
                'provider_url' => $formattedTrack->provider_url,
                'preview_url' => $formattedTrack->preview_url,
                'artwork_url' => $formattedTrack->artwork_url,
            ],
        );

        if (! $track->wasRecentlyCreated) {
            return;
        }

        $track->answers()->createMany([
            ['answer_type_id' => self::ARTIST_ANSWER_TYPE_ID, 'value' => $formattedTrack->artist_name],
            ['answer_type_id' => self::TITLE_ANSWER_TYPE_ID, 'value' => $titleCleaner->clean($formattedTrack->track_name)],
        ]);
    }
}
