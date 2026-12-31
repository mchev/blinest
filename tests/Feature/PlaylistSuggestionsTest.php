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
use App\Notifications\TrackSuggestionDeclined;
use App\Notifications\TrackSuggestionToReview;
use App\Services\Playlists\PlaylistSuggestionsService;
use App\Services\TrackSuggestions\SuggestionReviewNotifier;
use App\Services\TrackSuggestions\TrackSuggestionService;
use App\Services\TrackSuggestions\TrackSuggestionSubmissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class PlaylistSuggestionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_playlist_editor_sees_the_queue_of_their_playlist_only(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $otherPlaylist = Playlist::query()->create(['name' => 'Other', 'user_id' => $owner->id, 'is_public' => true]);
        $waiting = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => null]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $otherPlaylist->id]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'status' => TrackSuggestionStatus::Accepted]);

        $this->actingAs($owner)
            ->get(route('playlists.edit', $playlist))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.pending_suggestions', 1)
                ->missing('suggestions')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('suggestions.tab', 'review')
                    ->where('suggestions.counts.review', 1)
                    ->where('suggestions.counts.history', 1)
                    ->has('suggestions.items', 1)
                    ->where('suggestions.items.0.id', $waiting->id)
                    ->where('suggestions.items.0.checks', ['not_enough_requests'])
                )
            );
    }

    public function test_playlist_editor_who_does_not_moderate_the_room_adds_a_suggestion_to_the_playlist(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => null]);

        $this->actingAs($owner)
            ->post(route('playlists.suggestions.accept', [$playlist, $suggestion]))
            ->assertSessionHas('success');

        $this->assertSame(TrackSuggestionStatus::Accepted, $suggestion->refresh()->status);
        $this->assertDatabaseHas('tracks', ['id' => $suggestion->track_id, 'playlist_id' => $playlist->id]);
    }

    public function test_rejecting_tells_the_players_but_not_the_reviewer(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        $player = User::factory()->create();
        $suggestion->requesters()->attach([$player->id, $owner->id], ['created_at' => now()]);
        Notification::fake();

        $this->actingAs($owner)->post(route('playlists.suggestions.reject', [$playlist, $suggestion]), ['reason' => 'artist_well_represented']);

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::Rejected, $suggestion->status);
        $this->assertSame(TrackSuggestionRejectionReason::ArtistWellRepresented, $suggestion->rejection_reason);
        Notification::assertSentTo($player, TrackSuggestionDeclined::class, function (TrackSuggestionDeclined $notification) use ($player) {
            $data = $notification->toArray($player);

            return $data['reason'] === 'rejected' && $data['rejection_reason'] === 'artist_well_represented';
        });
        Notification::assertNotSentTo($owner, TrackSuggestionDeclined::class);
    }

    #[TestWith([[]], 'missing')]
    #[TestWith([['reason' => 'bad_taste']], 'unknown')]
    public function test_rejecting_requires_a_known_reason(array $payload): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);

        $this->actingAs($owner)
            ->post(route('playlists.suggestions.reject', [$playlist, $suggestion]), $payload)
            ->assertSessionHasErrors('reason');

        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
    }

    public function test_every_rejection_reason_has_a_label_and_a_message_in_each_language(): void
    {
        foreach (['fr', 'en', 'es'] as $locale) {
            $translations = json_decode((string) file_get_contents(lang_path($locale.'.json')), true);

            foreach (TrackSuggestionRejectionReason::cases() as $reason) {
                $this->assertArrayHasKey('Track suggestion rejection reason '.$reason->value, $translations, $locale);
                $this->assertArrayHasKey('Track suggestion rejection message '.$reason->value, $translations, $locale);
            }
        }
    }

    public function test_players_learn_their_song_is_already_in_the_playlist(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        $playlist->tracks()->create(['provider' => 'deezer', 'provider_id' => $suggestion->provider_id, 'preview_url' => 'deezer://'.$suggestion->provider_id, 'provider_url' => 'https://www.deezer.com/track/1', 'artwork_url' => 'https://cdn.example.com/cover.jpg', 'user_id' => $owner->id]);
        $player = User::factory()->create();
        $suggestion->requesters()->attach($player->id, ['created_at' => now()]);
        Notification::fake();

        app(TrackSuggestionService::class)->evaluate($suggestion);

        Notification::assertSentTo($player, TrackSuggestionDeclined::class, fn (TrackSuggestionDeclined $notification) => $notification->toArray($player)['reason'] === 'already_in_playlist');
    }

    public function test_old_imported_suggestions_are_declined_silently(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'source' => 'legacy']);
        $suggestion->requesters()->attach(User::factory()->create()->id, ['created_at' => now()]);
        Notification::fake();

        $this->actingAs($owner)->post(route('playlists.suggestions.reject', [$playlist, $suggestion]), ['reason' => 'other']);

        Notification::assertNothingSent();
    }

    public function test_only_editors_can_handle_the_suggestions_of_their_playlist(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        [, $otherRoom, $otherPlaylist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        $foreign = TrackSuggestion::factory()->matched()->create(['room_id' => $otherRoom->id, 'playlist_id' => $otherPlaylist->id]);

        $this->actingAs(User::factory()->create())
            ->post(route('playlists.suggestions.reject', [$playlist, $suggestion]), ['reason' => 'other'])
            ->assertForbidden();
        $this->actingAs($owner)
            ->post(route('playlists.suggestions.reject', [$playlist, $foreign]), ['reason' => 'other'])
            ->assertNotFound();

        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $foreign->refresh()->status);
    }

    public function test_pending_count_covers_the_moderated_playlists(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        TrackSuggestion::factory()->message()->create(['room_id' => $room->id]);
        TrackSuggestion::factory()->create(['room_id' => $room->id, 'status' => TrackSuggestionStatus::Rejected]);

        $this->assertSame(2, app(PlaylistSuggestionsService::class)->actionableCountFor($owner));
        $this->assertSame(0, app(PlaylistSuggestionsService::class)->actionableCountFor(User::factory()->create()));
    }

    public function test_playlist_moderators_are_asked_once_and_the_request_leaves_every_bell_when_handled(): void
    {
        [$owner, $room, $playlist] = $this->createPlaylistWithRoom();
        $moderator = User::factory()->create();
        $playlist->moderators()->attach($moderator->id);
        $suggestion = TrackSuggestion::factory()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'query' => 'Louane - Secret']);
        $service = app(TrackSuggestionService::class);

        $suggestion->update(['status' => TrackSuggestionStatus::NotFound]);
        app(SuggestionReviewNotifier::class)->notify($suggestion);
        $service->evaluate($suggestion->refresh());

        $this->assertSame(1, $moderator->unreadNotifications()->where('type', TrackSuggestionToReview::class)->count());
        $this->assertSame($playlist->id, $moderator->unreadNotifications()->first()->data['playlist']['id']);
        $this->assertSame(1, $owner->unreadNotifications()->where('type', TrackSuggestionToReview::class)->count());

        $this->actingAs($moderator)->post(route('playlists.suggestions.reject', [$playlist, $suggestion]), ['reason' => 'other'])->assertSessionHas('success');

        $this->assertDatabaseMissing('notifications', ['type' => TrackSuggestionToReview::class]);
    }

    public function test_old_imported_suggestions_do_not_ask_the_moderators(): void
    {
        [, $room, $playlist] = $this->createPlaylistWithRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'playlist_id' => $playlist->id, 'source' => 'legacy']);

        app(SuggestionReviewNotifier::class)->notify($suggestion);

        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_free_text_message_reaches_the_moderators_bell(): void
    {
        [$owner, $room] = $this->createPlaylistWithRoom();
        $player = User::factory()->create(['created_at' => now()->subMonths(3)]);

        app(TrackSuggestionSubmissionService::class)->submit($room, $player, [], "Pourquoi il n'y a plus de rap des années 90 dans ce salon, c'est vraiment dommage");

        $notification = $owner->unreadNotifications()->sole();
        $this->assertSame(TrackSuggestionToReview::class, $notification->type);
        $this->assertSame('message', $notification->data['kind']);
    }

    /**
     * @return array{0: User, 1: Room, 2: Playlist}
     */
    private function createPlaylistWithRoom(): array
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $room = Room::factory()->create([
            'user_id' => $owner->id,
            'category_id' => Category::factory()->create()->id,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $playlist = Playlist::query()->create(['name' => 'Official '.$room->id, 'user_id' => $owner->id, 'is_public' => true]);
        $playlist->moderators()->syncWithoutDetaching([$owner->id]);
        $room->playlists()->attach($playlist->id);

        return [$owner, $room, $playlist];
    }
}
