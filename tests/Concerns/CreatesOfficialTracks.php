<?php

namespace Tests\Concerns;

use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;

trait CreatesOfficialTracks
{
    /**
     * Tracks with a title and an artist, in an official (public) playlist.
     *
     * @return list<int>
     */
    protected function createOfficialTracks(int $count, bool $isPublic = true): array
    {
        $owner = User::factory()->create();
        $playlist = Playlist::create(['name' => 'Official', 'user_id' => $owner->id]);
        $playlist->forceFill(['is_public' => $isPublic])->save();

        return collect(range(1, $count))
            ->map(function (int $index) use ($playlist, $owner): int {
                $track = Track::create([
                    'playlist_id' => $playlist->id,
                    'user_id' => $owner->id,
                    'provider' => 'itunes',
                    'provider_id' => fake()->unique()->uuid(),
                    'preview_url' => fake()->url(),
                    'artwork_url' => fake()->url(),
                ]);
                $track->answers()->create(['answer_type_id' => 1, 'value' => "Artist {$playlist->id}-{$index}"]);
                $track->answers()->create(['answer_type_id' => 2, 'value' => "Title {$playlist->id}-{$index}"]);

                return $track->id;
            })
            ->all();
    }
}
