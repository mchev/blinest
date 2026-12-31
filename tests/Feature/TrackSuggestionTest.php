<?php

namespace Tests\Feature;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionRejectionReason;
use App\Enums\TrackSuggestionStatus;
use App\Jobs\ProcessDeletedTrack;
use App\Jobs\SendDiscordNotification;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\TotalScore;
use App\Models\Track;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Notifications\NewSuggestion;
use App\Notifications\TrackSuggestionAccepted;
use App\Notifications\TrackSuggestionDeclined;
use App\Notifications\TrackSuggestionToReview;
use App\Services\TrackSuggestions\AutoAcceptPolicy;
use App\Services\TrackSuggestions\PlaylistTrackIndex;
use App\Services\TrackSuggestions\TrackMatcher;
use App\Services\TrackSuggestions\TrackSuggestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class TrackSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private const DEEZER_ID = '3135556';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'track_suggestions.deezer.requests_per_second' => 1000,
            'track_suggestions.deezer.background_requests_per_second' => 1000,
        ]);
    }

    public function test_single_request_for_a_known_track_waits_for_review(): void
    {
        [$room] = $this->createPublicRoom();
        $this->fakeDeezerTrack(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger', 810329, '2001-03-12');

        $this->actingAs($this->createSuggester())
            ->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]])
            ->assertRedirect()
            ->assertSessionHas('success');

        $suggestion = TrackSuggestion::query()->sole();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->status);
        $this->assertSame('Daft Punk', $suggestion->artist_name);
        $this->assertSame(2001, $suggestion->release_year);
        $this->assertSame([AutoAcceptPolicy::NOT_ENOUGH_REQUESTS], $suggestion->checks);
    }

    public function test_second_player_requesting_the_same_track_adds_it_automatically(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        Notification::fake([TrackSuggestionAccepted::class]);
        [$room, $playlist] = $this->createPublicRoom();
        $this->fakeDeezerTrack(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger (Remastered 2011)', 810329, '2001-03-12');
        $firstPlayer = $this->createSuggester();
        $secondPlayer = $this->createSuggester();

        $this->actingAs($firstPlayer)->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);
        $this->actingAs($secondPlayer)->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $suggestion = TrackSuggestion::query()->sole();
        $this->assertSame(TrackSuggestionStatus::Accepted, $suggestion->status);
        $this->assertSame(2, $suggestion->requests_count);
        $this->assertNull($suggestion->reviewed_by);

        $track = Track::query()->where('playlist_id', $playlist->id)->where('provider_id', self::DEEZER_ID)->sole();
        $this->assertSame($track->id, $suggestion->track_id);
        $this->assertSame('deezer://'.self::DEEZER_ID, $track->preview_url);
        $this->assertSame(
            ['1' => 'Daft Punk', '2' => 'Harder, Better, Faster, Stronger'],
            $track->answers()->pluck('value', 'answer_type_id')->mapWithKeys(fn ($value, $type) => [(string) $type => $value])->all(),
        );
        Notification::assertSentTo([$firstPlayer, $secondPlayer], TrackSuggestionAccepted::class, fn (TrackSuggestionAccepted $notification) => $notification->suggestion->is($suggestion));
    }

    public function test_player_requesting_a_rejected_track_gets_the_same_reason_at_once(): void
    {
        Notification::fake();
        [$room] = $this->createPublicRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create([
            'room_id' => $room->id,
            'provider_id' => self::DEEZER_ID,
            'status' => TrackSuggestionStatus::Rejected,
            'rejection_reason' => 'not_well_known',
        ]);
        $firstPlayer = $this->createSuggester();
        $suggestion->requesters()->attach($firstPlayer->id, ['created_at' => now()]);
        $latePlayer = $this->createSuggester();

        $this->actingAs($latePlayer)->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $this->assertSame(TrackSuggestionStatus::Rejected, $suggestion->refresh()->status);
        Notification::assertSentTo($latePlayer, TrackSuggestionDeclined::class, fn (TrackSuggestionDeclined $notification) => $notification->toArray($latePlayer)['rejection_reason'] === 'not_well_known');
        Notification::assertNotSentTo($firstPlayer, TrackSuggestionDeclined::class);
    }

    public function test_free_text_request_for_a_track_added_earlier_is_answered(): void
    {
        Notification::fake();
        [$room, $playlist] = $this->createPublicRoom();
        Track::query()->create([
            'playlist_id' => $playlist->id,
            'user_id' => $playlist->user_id,
            'provider' => 'deezer',
            'provider_id' => self::DEEZER_ID,
            'preview_url' => 'deezer://'.self::DEEZER_ID,
            'artwork_url' => 'https://cdn.example.com/a.jpg',
        ]);
        $accepted = TrackSuggestion::factory()->matched()->create([
            'room_id' => $room->id,
            'provider_id' => self::DEEZER_ID,
            'match_key' => app(TrackMatcher::class)->matchKey('Daft Punk', 'One More Time'),
            'status' => TrackSuggestionStatus::Accepted,
        ]);
        $payload = $this->deezerTrackPayload(self::DEEZER_ID, 'Daft Punk', 'One More Time', 900000, '2000-11-30');
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/search*' => Http::response(['data' => [$payload]]),
            'api.deezer.com/track/'.self::DEEZER_ID => Http::response($payload),
        ]);
        $player = $this->createSuggester();

        $this->actingAs($player)->post(route('rooms.suggestions', $room->id), ['suggestion' => 'Daft Punk - One More Time']);

        $this->assertTrue(TrackSuggestion::query()->sole()->is($accepted));
        Notification::assertSentToTimes($player, TrackSuggestionDeclined::class, 1);
        Notification::assertSentTo($player, TrackSuggestionDeclined::class, fn (TrackSuggestionDeclined $notification) => $notification->toArray($player)['reason'] === 'already_in_playlist');
    }

    public function test_asking_again_for_a_song_removed_since_goes_back_to_the_moderators(): void
    {
        [$room, $playlist] = $this->createPublicRoom();
        $moderator = User::factory()->create();
        $playlist->moderators()->attach($moderator->id);
        $suggestion = TrackSuggestion::factory()->matched()->create([
            'room_id' => $room->id,
            'playlist_id' => $playlist->id,
            'provider_id' => self::DEEZER_ID,
            'popularity' => 900000,
            'status' => TrackSuggestionStatus::Accepted,
            'reviewed_at' => now()->subMonth(),
        ]);
        $track = Track::query()->create([
            'playlist_id' => $playlist->id, 'user_id' => $moderator->id, 'provider' => 'deezer', 'provider_id' => self::DEEZER_ID,
            'preview_url' => 'deezer://'.self::DEEZER_ID, 'artwork_url' => 'https://example.com/a.jpg',
        ]);
        $this->assertTrue(app(PlaylistTrackIndex::class)->roomContains($room, 'deezer', self::DEEZER_ID, null));
        (new ProcessDeletedTrack($track))->handle();
        $answeredPlayer = $this->createSuggester();
        $suggestion->requesters()->attach($answeredPlayer->id, ['created_at' => now()->subMonth()]);
        $player = $this->createSuggester();

        $this->actingAs($player)->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->status);
        $this->assertSame([AutoAcceptPolicy::REMOVED_SINCE], $suggestion->checks);
        $this->assertSame($player->id, $suggestion->user_id);
        $this->assertSame(1, $moderator->unreadNotifications()->where('type', TrackSuggestionToReview::class)->count());

        // Neither the daily run nor another request adds it without a moderator.
        $this->artisan('suggestions:reevaluate')->assertSuccessful();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
        $this->assertSame(1, $moderator->unreadNotifications()->where('type', TrackSuggestionToReview::class)->count());

        Notification::fake();
        app(TrackSuggestionService::class)->reject($suggestion, $moderator, TrackSuggestionRejectionReason::OffTheme);

        Notification::assertSentToTimes($player, TrackSuggestionDeclined::class, 1);
        Notification::assertNotSentTo($answeredPlayer, TrackSuggestionDeclined::class);
    }

    public function test_free_text_request_for_a_song_removed_since_goes_back_to_the_moderators(): void
    {
        [$room, $playlist] = $this->createPublicRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create([
            'room_id' => $room->id,
            'playlist_id' => $playlist->id,
            'provider_id' => self::DEEZER_ID,
            'match_key' => app(TrackMatcher::class)->matchKey('Daft Punk', 'One More Time'),
            'status' => TrackSuggestionStatus::AlreadyInPlaylist,
            'source' => 'legacy',
        ]);
        $payload = $this->deezerTrackPayload(self::DEEZER_ID, 'Daft Punk', 'One More Time', 900000, '2000-11-30');
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/search*' => Http::response(['data' => [$payload]]),
            'api.deezer.com/track/'.self::DEEZER_ID => Http::response($payload),
        ]);

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['suggestion' => 'Daft Punk - One More Time']);

        $this->assertSame($suggestion->id, TrackSuggestion::query()->sole()->id);
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->refresh()->status);
        $this->assertSame(1, User::query()->findOrFail($playlist->user_id)->unreadNotifications()->where('type', TrackSuggestionToReview::class)->count());
    }

    public function test_handling_many_suggestions_of_the_same_player_sends_no_email(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        Event::fake([MessageSending::class]);
        [$room, $playlist] = $this->createPublicRoom();
        $moderator = User::factory()->create();
        $playlist->moderators()->attach($moderator->id);
        $player = User::factory()->create(['email_verified_at' => now()]);
        $suggestions = TrackSuggestion::factory()->matched()->count(4)->create(['room_id' => $room->id, 'playlist_id' => $playlist->id]);
        $suggestions->each(fn (TrackSuggestion $suggestion) => $suggestion->requesters()->attach($player->id, ['created_at' => now()]));

        foreach ($suggestions as $index => $suggestion) {
            $this->actingAs($moderator)
                ->post(route('playlists.suggestions.'.($index < 3 ? 'accept' : 'reject'), [$playlist, $suggestion]), ['reason' => 'other'])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(4, $player->unreadNotifications()->count());
        Event::assertNotDispatched(MessageSending::class);
    }

    public function test_player_follows_their_own_suggestions_only(): void
    {
        [$room] = $this->createPublicRoom();
        $player = User::factory()->create();
        $rejected = TrackSuggestion::factory()->matched()->create(['room_id' => $room->id, 'status' => TrackSuggestionStatus::Rejected, 'rejection_reason' => 'off_theme']);
        $notFound = TrackSuggestion::factory()->create(['room_id' => $room->id, 'status' => TrackSuggestionStatus::NotFound]);
        $message = TrackSuggestion::factory()->message()->create(['room_id' => $room->id]);
        $rejected->requesters()->attach($player->id, ['created_at' => now()->subDay()]);
        $notFound->requesters()->attach($player->id, ['created_at' => now()]);
        $message->requesters()->attach($player->id, ['created_at' => now()]);
        TrackSuggestion::factory()->matched()->create(['room_id' => $room->id])->requesters()->attach(User::factory()->create()->id, ['created_at' => now()]);

        $this->actingAs($player)
            ->getJson(route('suggestions.mine'))
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $notFound->id)
            ->assertJsonPath('0.status', 'in_review')
            ->assertJsonPath('1.id', $rejected->id)
            ->assertJsonPath('1.status', 'rejected')
            ->assertJsonPath('1.rejection_reason', 'off_theme')
            ->assertJsonPath('1.room.name', $room->name);
    }

    public function test_guest_cannot_follow_suggestions(): void
    {
        $this->getJson(route('suggestions.mine'))->assertUnauthorized();
    }

    public function test_track_a_moderator_removed_is_not_added_back_automatically(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        [$room, $playlist] = $this->createPublicRoom();
        $this->fakeDeezerTrack(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger', 810329, '2001-03-12');
        $moderator = User::factory()->create();
        $room->moderators()->attach($moderator->id);
        $removed = Track::query()->create([
            'playlist_id' => $playlist->id, 'user_id' => $moderator->id, 'provider' => 'deezer', 'provider_id' => self::DEEZER_ID,
            'preview_url' => 'deezer://'.self::DEEZER_ID, 'artwork_url' => 'https://example.com/a.jpg',
        ]);
        (new ProcessDeletedTrack($removed, $moderator))->handle();
        $this->assertDatabaseHas('playlist_track_removals', ['playlist_id' => $playlist->id, 'provider_id' => self::DEEZER_ID, 'removed_by' => $moderator->id]);

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);
        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $suggestion = TrackSuggestion::query()->sole();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->status);
        $this->assertSame([AutoAcceptPolicy::PREVIOUSLY_REMOVED], $suggestion->checks);

        $this->actingAs($moderator)->post(route('moderation.suggestions.accept', $suggestion))->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('playlist_track_removals', ['playlist_id' => $playlist->id, 'provider_id' => self::DEEZER_ID]);
    }

    public function test_tracks_removed_automatically_are_not_remembered(): void
    {
        [, $playlist] = $this->createPublicRoom();
        $track = Track::query()->create([
            'playlist_id' => $playlist->id, 'user_id' => $playlist->user_id, 'provider' => 'deezer', 'provider_id' => '42',
            'preview_url' => 'deezer://42', 'artwork_url' => 'https://example.com/a.jpg',
        ]);

        (new ProcessDeletedTrack($track))->handle();

        $this->assertDatabaseCount('playlist_track_removals', 0);
    }

    public function test_free_text_is_matched_and_comments_are_kept_for_moderators(): void
    {
        [$room] = $this->createPublicRoom();
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/search/track*' => Http::response(['data' => [
                $this->deezerTrackPayload('560281', 'Faithless', 'God Is a DJ', 555567),
                $this->deezerTrackPayload('1641983052', 'Antoine Revel', 'God Is a DJ (feat. Faithless)', 109033),
            ]]),
            'api.deezer.com/track/560281' => Http::response($this->deezerTrackPayload('560281', 'Faithless', 'God Is a DJ', 555567, '1998-08-24')),
        ]);

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), [
            'suggestion' => "Faithless - God Is A DJ\nEst-ce que vous pourriez mettre plus de titres des années 90 dans cette salle, ce serait top ?",
        ]);

        $track = TrackSuggestion::query()->where('kind', TrackSuggestionKind::Track)->sole();
        $this->assertSame('560281', $track->provider_id);
        $this->assertSame(100, $track->match_score);
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $track->status);

        $message = TrackSuggestion::query()->where('kind', TrackSuggestionKind::Message)->sole();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $message->status);
        $this->assertStringContainsString('années 90', $message->body);
    }

    public function test_song_already_in_the_room_is_closed_even_from_another_release(): void
    {
        [$room, $playlist] = $this->createPublicRoom();
        $existing = Track::query()->create([
            'playlist_id' => $playlist->id,
            'user_id' => $playlist->user_id,
            'provider' => 'deezer',
            'provider_id' => '999',
            'preview_url' => 'deezer://999',
            'artwork_url' => 'https://cdn.example.com/a.jpg',
        ]);
        $existing->answers()->create(['answer_type_id' => 1, 'value' => 'Daft Punk']);
        $existing->answers()->create(['answer_type_id' => 2, 'value' => 'Harder Better Faster Stronger']);
        $this->fakeDeezerTrack(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger', 810329, '2001-03-12');

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $this->assertSame(TrackSuggestionStatus::AlreadyInPlaylist, TrackSuggestion::query()->sole()->status);
    }

    public function test_decade_room_keeps_tracks_from_another_decade_for_review(): void
    {
        [$room] = $this->createPublicRoom('annees-80');
        $this->fakeDeezerTrack(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger', 810329, '2001-03-12');

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);
        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID]]);

        $suggestion = TrackSuggestion::query()->sole();
        $this->assertSame(TrackSuggestionStatus::NeedsReview, $suggestion->status);
        $this->assertSame([AutoAcceptPolicy::ERA_MISMATCH], $suggestion->checks);
    }

    public function test_daily_reevaluation_adds_suggestions_held_by_yesterdays_limit(): void
    {
        Queue::fake([SendDiscordNotification::class]);
        [$room, $playlist] = $this->createPublicRoom();
        $suggestion = TrackSuggestion::factory()->matched()->create([
            'room_id' => $room->id,
            'playlist_id' => $playlist->id,
            'requests_count' => 3,
            'release_year' => 2001,
            'checks' => [AutoAcceptPolicy::DAILY_LIMIT],
        ]);

        $this->artisan('suggestions:reevaluate')->assertSuccessful();

        $suggestion->refresh();
        $this->assertSame(TrackSuggestionStatus::Accepted, $suggestion->status);
        $this->assertSame($playlist->id, Track::query()->findOrFail($suggestion->track_id)->playlist_id);
    }

    public function test_deezer_quota_error_pauses_catalogue_calls_and_keeps_the_suggestion_pending(): void
    {
        [$room] = $this->createPublicRoom();
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/*' => Http::response(['error' => ['type' => 'Exception', 'message' => 'Quota limit exceeded', 'code' => 4]]),
        ]);

        $this->actingAs($this->createSuggester())->post(route('rooms.suggestions', $room->id), ['tracks' => [self::DEEZER_ID, '42']]);

        $this->assertSame(
            [TrackSuggestionStatus::Pending, TrackSuggestionStatus::Pending],
            TrackSuggestion::query()->pluck('status')->all(),
        );
        Http::assertSentCount(1);
    }

    public function test_private_room_suggestion_still_notifies_its_moderators(): void
    {
        Notification::fake();
        [$room] = $this->createPublicRoom();
        $room->update(['is_public' => false]);
        $moderator = User::factory()->create();
        $room->moderators()->attach($moderator->id);

        $this->actingAs($this->createSuggester())
            ->post(route('rooms.suggestions', $room->id), ['suggestion' => 'Louane - Secret'])
            ->assertSessionHas('success');

        Notification::assertSentTo($moderator, NewSuggestion::class);
        $this->assertDatabaseCount('track_suggestions', 0);
    }

    public function test_new_players_cannot_send_suggestions(): void
    {
        [$room] = $this->createPublicRoom();

        $this->actingAs(User::factory()->create())
            ->post(route('rooms.suggestions', $room->id), ['suggestion' => 'Louane - Secret'])
            ->assertForbidden();

        $this->assertDatabaseCount('track_suggestions', 0);
    }

    public function test_suggestion_needs_a_track_or_a_message(): void
    {
        [$room] = $this->createPublicRoom();

        $this->actingAs($this->createSuggester())
            ->post(route('rooms.suggestions', $room->id), ['tracks' => [], 'suggestion' => ''])
            ->assertSessionHasErrors('suggestion');
    }

    public function test_search_flags_songs_already_in_the_room(): void
    {
        [$room, $playlist] = $this->createPublicRoom();
        Track::query()->create([
            'playlist_id' => $playlist->id,
            'user_id' => $playlist->user_id,
            'provider' => 'deezer',
            'provider_id' => self::DEEZER_ID,
            'preview_url' => 'deezer://'.self::DEEZER_ID,
            'artwork_url' => 'https://cdn.example.com/a.jpg',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/search/track*' => Http::response(['data' => [
                $this->deezerTrackPayload(self::DEEZER_ID, 'Daft Punk', 'Harder, Better, Faster, Stronger', 810329),
                $this->deezerTrackPayload('77', 'Daft Punk', 'One More Time', 900000),
            ]]),
        ]);

        $this->actingAs($this->createSuggester())
            ->getJson(route('rooms.suggestions.search', ['room' => $room->id, 'term' => 'daft punk']))
            ->assertOk()
            ->assertJsonPath('0.status', 'in_room')
            ->assertJsonPath('1.status', null);
    }

    public function test_search_is_not_blocked_by_requests_made_while_playing(): void
    {
        [$room] = $this->createPublicRoom();
        $suggester = $this->createSuggester();
        Http::fake(['api.deezer.com/search/track*' => Http::response(['data' => []])]);

        // Answer checks and room polling use plain "throttle:N,1", whose counter is keyed by the user alone.
        for ($attempt = 0; $attempt < 100; $attempt++) {
            RateLimiter::hit(sha1((string) $suggester->id));
        }

        $this->actingAs($suggester)
            ->getJson(route('rooms.suggestions.search', ['room' => $room->id, 'term' => 'daft punk']))
            ->assertOk();
    }

    /**
     * @return array{0: Room, 1: Playlist}
     */
    private function createPublicRoom(string $slug = 'rap-fr'): array
    {
        $owner = User::factory()->create();
        $room = Room::factory()->create([
            'user_id' => $owner->id,
            'category_id' => Category::factory()->create()->id,
            'slug' => $slug,
            'is_public' => true,
            'is_active' => true,
            'is_featured' => false,
            'password' => null,
            'deleted_at' => null,
        ]);
        $playlist = Playlist::query()->create(['name' => 'Official', 'user_id' => $owner->id, 'is_public' => true]);
        $room->playlists()->attach($playlist->id);

        return [$room, $playlist];
    }

    private function createSuggester(): User
    {
        $user = User::factory()->create(['created_at' => now()->subMonths(3)]);
        TotalScore::create([
            'totalscorable_type' => User::class,
            'totalscorable_id' => $user->id,
            'room_id' => Room::query()->value('id'),
            'score' => 600,
        ]);

        return $user;
    }

    private function fakeDeezerTrack(string $id, string $artist, string $title, int $rank, string $releaseDate): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.deezer.com/track/'.$id => Http::response($this->deezerTrackPayload($id, $artist, $title, $rank, $releaseDate)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function deezerTrackPayload(string $id, string $artist, string $title, int $rank, ?string $releaseDate = null): array
    {
        return array_filter([
            'id' => (int) $id,
            'readable' => true,
            'title' => $title,
            'title_short' => $title,
            'link' => 'https://www.deezer.com/track/'.$id,
            'rank' => $rank,
            'preview' => 'https://cdnt-preview.dzcdn.net/'.$id.'.mp3',
            'release_date' => $releaseDate,
            'artist' => ['name' => $artist],
            'album' => ['title' => 'Album', 'cover_medium' => 'https://cdn.example.com/'.$id.'.jpg'],
        ], fn ($value) => $value !== null);
    }
}
