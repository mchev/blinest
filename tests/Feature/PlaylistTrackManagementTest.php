<?php

namespace Tests\Feature;

use App\Models\AnswerType;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaylistTrackManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthorized_user_cannot_add_track_to_playlist(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $playlist = Playlist::create([
            'name' => 'Private playlist',
            'user_id' => $owner->id,
        ]);

        $response = $this->actingAs($intruder)->post(route('playlists.tracks.store', $playlist), [
            'provider' => 'youtube',
            'provider_id' => 'abc123',
            'provider_url' => 'https://youtube.com/watch?v=abc123',
            'artist_name' => 'Artist',
            'track_name' => 'Track',
            'preview_url' => 'abc123',
            'artwork_url' => 'https://example.com/art.jpg',
        ]);

        $response->assertForbidden();
    }

    public function test_search_matches_keywords_spread_over_several_answers(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::query()->create(['name' => 'Search', 'user_id' => $owner->id]);
        $artist = AnswerType::create(['name' => 'Artist']);
        $title = AnswerType::create(['name' => 'Title']);
        $wanted = $this->trackWithAnswers($playlist, $owner, [$artist->id => 'Daft Punk', $title->id => 'One More Time']);
        $this->trackWithAnswers($playlist, $owner, [$artist->id => 'Daft Punk', $title->id => 'Around the World']);
        $this->trackWithAnswers($playlist, $owner, [$artist->id => 'Queen', $title->id => 'One Vision']);

        $this->actingAs($owner)
            ->get(route('playlists.edit', ['playlist' => $playlist, 'search' => 'daft one']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('tracks.data', 1)
                ->where('tracks.data.0.id', $wanted->id)
            );
    }

    public function test_playlist_edit_opens_with_a_legacy_track_without_creation_date(): void
    {
        $owner = User::factory()->create();
        $playlist = Playlist::query()->create(['name' => 'Legacy', 'user_id' => $owner->id]);
        $track = $this->trackWithAnswers($playlist, $owner, []);
        Track::query()->whereKey($track->id)->toBase()->update(['created_at' => null]);

        $this->actingAs($owner)
            ->get(route('playlists.edit', $playlist))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('tracks.data.0.created_at', null));
    }

    public function test_owner_add_track_redirects_back_to_playlist_edit(): void
    {
        $owner = User::factory()->create();

        $playlist = Playlist::create([
            'name' => 'Test playlist',
            'user_id' => $owner->id,
        ]);

        $response = $this->actingAs($owner)
            ->from(route('playlists.edit', $playlist))
            ->post(route('playlists.tracks.store', $playlist), [
                'provider' => 'youtube',
                'provider_id' => 'abc123',
                'provider_url' => 'https://youtube.com/watch?v=abc123',
                'artist_name' => 'Artist',
                'track_name' => 'Track',
                'preview_url' => 'abc123',
                'artwork_url' => 'https://example.com/art.jpg',
            ]);

        $response->assertRedirect(route('playlists.edit', $playlist));
        $this->assertDatabaseHas('tracks', [
            'playlist_id' => $playlist->id,
            'provider_id' => 'abc123',
        ]);
    }

    /**
     * @param  array<int, string>  $answers  answer type id => value
     */
    private function trackWithAnswers(Playlist $playlist, User $owner, array $answers): Track
    {
        $track = Track::query()->create([
            'playlist_id' => $playlist->id,
            'user_id' => $owner->id,
            'provider' => 'deezer',
            'provider_id' => (string) fake()->unique()->numberBetween(1, 999999),
            'preview_url' => 'deezer://preview',
            'artwork_url' => 'https://example.com/art.jpg',
        ]);

        foreach ($answers as $typeId => $value) {
            TrackAnswer::create(['track_id' => $track->id, 'answer_type_id' => $typeId, 'value' => $value, 'score' => 1]);
        }

        return $track;
    }
}
