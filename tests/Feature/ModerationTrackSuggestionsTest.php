<?php

namespace Tests\Feature;

use App\Enums\TrackSuggestionRejectionReason;
use App\Enums\TrackSuggestionStatus;
use App\Jobs\SendDiscordNotification;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Notifications\TrackSuggestionAccepted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ModerationTrackSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_moderator_only_sees_suggestions_of_their_rooms(): void
    {
        [$moderator, $room] = $this->createModeratedRoom();
        [, $otherRoom] = $this->createModeratedRoom();
        $visible = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $otherRoom->id]);

        $this->actingAs($moderator)
            ->get(route('moderation.suggestions.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Moderation/TrackSuggestions')
                ->has('suggestions.data', 1)
                ->where('suggestions.data.0.id', $visible->id)
                ->where('counts.review', 1)
            );
    }

    public function test_messages_tab_lists_messages_only(): void
    {
        [$moderator, $room] = $this->createModeratedRoom();
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id]);
        $message = TrackSuggestion::factory()->message()->create(['room_id' => $room->id]);

        $this->actingAs($moderator)
            ->get(route('moderation.suggestions.index', ['tab' => 'messages']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('suggestions.data', 1)
                ->where('suggestions.data.0.id', $message->id)
            );
    }

    public function test_moderator_accepts_a_suggestion_into_the_chosen_playlist(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        [$moderator, $room, $playlist] = $this->createModeratedRoom();
        $secondPlaylist = Playlist::query()->create(['name' => 'Second', 'user_id' => $moderator->id]);
        $room->playlists()->attach($secondPlaylist->id);
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => null]);
        $player = User::factory()->create();
        $suggestion->requesters()->attach([$player->id, $moderator->id], ['created_at' => now()]);
        Notification::fake([TrackSuggestionAccepted::class]);

        $this->actingAs($moderator)
            ->post(route('moderation.suggestions.accept', $suggestion), ['playlist_id' => $secondPlaylist->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        Notification::assertSentTo($player, TrackSuggestionAccepted::class);
        Notification::assertNotSentTo($moderator, TrackSuggestionAccepted::class);

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::Accepted, $suggestion->status);
        $this->assertSame($moderator->id, $suggestion->reviewed_by);
        $this->assertDatabaseHas('tracks', [
            'id' => $suggestion->track_id,
            'playlist_id' => $secondPlaylist->id,
            'provider_id' => $suggestion->provider_id,
            'user_id' => $moderator->id,
        ]);
        $this->assertDatabaseMissing('tracks', ['playlist_id' => $playlist->id]);
    }

    public function test_accepting_into_a_playlist_of_another_room_is_refused(): void
    {
        [$moderator, $room] = $this->createModeratedRoom();
        [, , $foreignPlaylist] = $this->createModeratedRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id]);

        $this->actingAs($moderator)
            ->post(route('moderation.suggestions.accept', $suggestion), ['playlist_id' => $foreignPlaylist->id])
            ->assertSessionHasErrors('playlist_id');

        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
        $this->assertDatabaseCount('tracks', 0);
    }

    public function test_moderator_of_another_room_cannot_review(): void
    {
        [, $room] = $this->createModeratedRoom();
        [$otherModerator] = $this->createModeratedRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id]);

        $this->actingAs($otherModerator)
            ->post(route('moderation.suggestions.reject', $suggestion))
            ->assertForbidden();

        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
    }

    public function test_moderator_rejects_a_suggestion(): void
    {
        [$moderator, $room] = $this->createModeratedRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id]);

        $this->actingAs($moderator)->post(route('moderation.suggestions.reject', $suggestion), ['reason' => 'off_theme'])->assertSessionHas('success');

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::Rejected, $suggestion->status);
        $this->assertSame(TrackSuggestionRejectionReason::OffTheme, $suggestion->rejection_reason);
        $this->assertSame($moderator->id, $suggestion->reviewed_by);
    }

    public function test_moderator_marks_a_message_as_handled(): void
    {
        [$moderator, $room] = $this->createModeratedRoom();
        $message = TrackSuggestion::factory()->message()->create(['room_id' => $room->id]);

        $this->actingAs($moderator)->post(route('moderation.suggestions.archive', $message))->assertSessionHas('success');

        $this->assertSame(TrackSuggestionStatus::Archived, $message->refresh()->status);
    }

    public function test_moderator_points_a_not_found_suggestion_to_a_catalogue_track(): void
    {
        config(['track_suggestions.deezer.requests_per_second' => 1000, 'track_suggestions.deezer.background_requests_per_second' => 1000]);
        [$moderator, $room] = $this->createModeratedRoom();
        $suggestion = TrackSuggestion::factory()->create([
            'room_id' => $room->id,
            'status' => TrackSuggestionStatus::NotFound,
            'query' => 'la chanson de queen dans wayne world',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/1234' => Http::response([
                'id' => 1234,
                'readable' => true,
                'title_short' => 'Bohemian Rhapsody',
                'link' => 'https://www.deezer.com/track/1234',
                'rank' => 900000,
                'preview' => 'https://cdnt-preview.dzcdn.net/1234.mp3',
                'release_date' => '1975-10-31',
                'artist' => ['name' => 'Queen'],
                'album' => ['title' => 'A Night at the Opera', 'cover_medium' => 'https://cdn.example.com/1234.jpg'],
            ]),
        ]);

        $this->actingAs($moderator)
            ->post(route('moderation.suggestions.rematch', $suggestion), ['provider_id' => '1234'])
            ->assertSessionHas('success');

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->status);
        $this->assertSame('Queen', $suggestion->artist_name);
        $this->assertSame('1234', $suggestion->provider_id);
    }

    public function test_guest_cannot_access_suggestions_moderation(): void
    {
        $this->get(route('moderation.suggestions.index'))->assertRedirect(route('login'));
    }

    /**
     * @return array{0: User, 1: Room, 2: Playlist}
     */
    private function createModeratedRoom(): array
    {
        $moderator = User::factory()->create(['email_verified_at' => now()]);
        $room = Room::factory()->create([
            'user_id' => $moderator->id,
            'category_id' => Category::factory()->create()->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $room->moderators()->attach($moderator->id);
        $playlist = Playlist::query()->create(['name' => 'Official '.$room->id, 'user_id' => $moderator->id, 'is_public' => true]);
        $room->playlists()->attach($playlist->id);

        return [$moderator, $room, $playlist];
    }
}
