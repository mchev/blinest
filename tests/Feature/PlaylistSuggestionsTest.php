<?php

namespace Tests\Feature;

use App\Enums\TrackSuggestionStatus;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlaylistSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_playlist_editors_see_what_happened_to_the_suggestions_of_their_playlist(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $moderator = User::factory()->create();
        $otherPlaylist = Playlist::query()->create(['name' => 'Other', 'user_id' => $owner->id, 'is_public' => true]);

        $autoAdded = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'status' => TrackSuggestionStatus::Accepted, 'checks' => null]);
        $addedByModerator = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'status' => TrackSuggestionStatus::Accepted, 'reviewed_by' => $moderator->id, 'checks' => null]);
        $waiting = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => null]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $otherPlaylist->id]);

        $this->actingAs($owner)
            ->get(route('playlists.edit', $playlist))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->missing('suggestions')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('suggestions.counts.all', 3)
                    ->where('suggestions.counts.added', 2)
                    ->where('suggestions.counts.waiting', 1)
                    ->has('suggestions.items', 3)
                    ->where('suggestions.items', fn ($items) => collect($items)->pluck('automatic', 'id')->sortKeys()->all() === [
                        $autoAdded->id => true,
                        $addedByModerator->id => false,
                        $waiting->id => true,
                    ])
                )
            );
    }

    public function test_status_filter_and_moderation_link_for_room_moderators(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $room->moderators()->attach($owner->id);

        $waiting = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'status' => TrackSuggestionStatus::AlreadyInPlaylist]);

        $this->actingAs($owner)
            ->get(route('playlists.edit', ['playlist' => $playlist, 'suggestions_status' => 'waiting']))
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('suggestions.filter', 'waiting')
                    ->has('suggestions.items', 1)
                    ->where('suggestions.items.0.id', $waiting->id)
                    ->where('suggestions.items.0.checks', ['not_enough_requests'])
                    ->where('suggestions.items.0.moderation_url', fn (string $url) => str_contains($url, 'tab=review') && str_contains($url, 'room_id='.$room->id))
                )
            );
    }

    public function test_moderation_link_is_hidden_from_editors_who_cannot_review_the_room(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);

        $this->actingAs($owner)
            ->get(route('playlists.edit', $playlist))
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('suggestions.items.0.moderation_url', null))
            );
    }

    /**
     * @return array{0: User, 1: Room, 2: Playlist}
     */
    private function createPlaylistWithRoom(): array
    {
        $owner = User::factory()->create();
        $room = Room::factory()->create([
            'user_id' => $owner->id,
            'category_id' => Category::factory()->create()->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $playlist = Playlist::query()->create(['name' => 'Official', 'user_id' => $owner->id, 'is_public' => true]);
        $room->playlists()->attach($playlist->id);

        return [$owner, $room, $playlist];
    }
}
