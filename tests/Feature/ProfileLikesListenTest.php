<?php

namespace Tests\Feature;

use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfileLikesListenTest extends TestCase
{
    use RefreshDatabase;

    public function test_liked_tracks_link_to_their_provider_page_except_uploaded_files(): void
    {
        $profileUser = User::factory()->create(['is_guest' => false]);
        $this->like($profileUser, $this->track('spotify', 'abc123'));
        $this->like($profileUser, $this->track('local', 'upload.mp3', 'https://cdn.example.com/uploads/upload.mp3'));

        $this->actingAs(User::factory()->create(['is_guest' => false]))
            ->get(route('user.profile', ['user' => $profileUser, 'tab' => 'likes']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('likes.data', 2)
                ->where('likes.data', fn ($likes) => collect($likes)->pluck('provider_url', 'provider')->sortKeys()->all() === [
                    'local' => null,
                    'spotify' => 'https://open.spotify.com/track/abc123',
                ]));
    }

    public function test_the_excerpt_of_a_liked_track_is_served_on_demand(): void
    {
        $profileUser = User::factory()->create(['is_guest' => false]);
        $track = $this->track('spotify', 'abc123');
        $this->like($profileUser, $track);

        $this->actingAs(User::factory()->create(['is_guest' => false]))
            ->getJson(route('user.profile.likes.preview', [$profileUser, $track]))
            ->assertOk()
            ->assertExactJson(['audio' => 'https://p.scdn.co/preview/abc123']);
    }

    public function test_only_the_excerpts_of_liked_tracks_are_served(): void
    {
        $profileUser = User::factory()->create(['is_guest' => false]);
        $track = $this->track('spotify', 'abc123');

        $this->actingAs(User::factory()->create(['is_guest' => false]))
            ->getJson(route('user.profile.likes.preview', [$profileUser, $track]))
            ->assertNotFound();
    }

    private function track(string $provider, string $providerId, ?string $providerUrl = null): Track
    {
        $owner = User::factory()->create();

        return Track::create([
            'playlist_id' => Playlist::create(['name' => 'Likes', 'user_id' => $owner->id, 'is_public' => true])->id,
            'user_id' => $owner->id,
            'provider' => $provider,
            'provider_id' => $providerId,
            'provider_url' => $providerUrl,
            'preview_url' => 'https://p.scdn.co/preview/'.$providerId,
            'artwork_url' => 'https://example.com/artwork.jpg',
        ]);
    }

    private function like(User $user, Track $track): void
    {
        $user->votes()->create([
            'votable_id' => $track->id,
            'votable_type' => $track->getMorphClass(),
            'votes' => 1,
        ]);
    }
}
