<?php

namespace Tests\Feature;

use App\Events\NewScore;
use App\Events\UserHasFoundAllTheAnswers;
use App\Models\AnswerType;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\Round;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Redis;
use Tests\Concerns\GrantsRoomParticipation;
use Tests\TestCase;

class RoundAnswerSubmissionTest extends TestCase
{
    use GrantsRoomParticipation;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        try {
            Redis::ping();
            Redis::flushdb();
        } catch (\Exception $e) {
            $this->markTestSkipped('Redis is not available: '.$e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        try {
            Redis::flushdb();
        } catch (\Exception $e) {
            // ignore
        }

        parent::tearDown();
    }

    public function test_sequential_submissions_accumulate_words_for_multi_part_answers(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player, $artistAnswer, $titleAnswer] = $this->createRoundWithArtistAndTitleAnswers();

        $artistResponse = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 3.0,
        ]);

        $artistResponse->assertOk();
        $this->assertCount(1, $artistResponse->json('good_answers'));
        $this->assertSame($artistAnswer->id, $artistResponse->json('good_answers.0.id'));

        $titleResponse = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'One More Time',
            'words' => $artistResponse->json('words'),
            'currentTime' => 4.5,
        ]);

        $titleResponse->assertOk();
        $this->assertCount(1, $titleResponse->json('good_answers'));
        $this->assertSame($titleAnswer->id, $titleResponse->json('good_answers.0.id'));
    }

    public function test_opus_number_is_only_accepted_with_the_game_in_the_same_guess(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $game = TrackAnswer::create(['track_id' => $track->id, 'answer_type_id' => AnswerType::create(['name' => 'Game'])->id, 'value' => 'Final Fantasy', 'score' => 1.0]);
        $opus = TrackAnswer::create(['track_id' => $track->id, 'answer_type_id' => AnswerType::create(['name' => 'Opus'])->id, 'value' => '8', 'score' => 1.0]);
        Cache::forget(Track::answersCacheKey($track->id));

        $numberOnly = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), ['text' => '8', 'words' => [], 'currentTime' => 3.0]);
        $this->assertSame([], $numberOnly->json('good_answers'));

        $withGame = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), ['text' => 'Final Fantasy 8', 'words' => $numberOnly->json('words'), 'currentTime' => 4.0]);
        $this->assertEqualsCanonicalizing([$game->id, $opus->id], array_column($withGame->json('good_answers'), 'id'));
    }

    public function test_speed_bonus_is_denied_when_client_clock_was_frozen_by_pausing_audio(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['current_track_started_at' => now()->subSeconds(20)]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 1.0,
        ]);

        $response->assertOk();
        Event::assertDispatched(NewScore::class, fn (NewScore $event): bool => $event->score['answers'][0]['speedBonus'] === false);
    }

    public function test_speed_bonus_is_granted_when_client_clock_lags_slightly_behind_server(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['current_track_started_at' => now()->subSeconds(4)]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 2.0,
        ]);

        $response->assertOk();
        Event::assertDispatched(NewScore::class, fn (NewScore $event): bool => $event->score['answers'][0]['speedBonus'] === true);
    }

    public function test_player_gets_back_only_their_own_found_answers_of_the_round(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player, $artistAnswer] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['current_track_started_at' => now()->subSeconds(3)]);
        $otherPlayer = User::factory()->create();
        $this->grantRoomParticipation($round->room, $otherPlayer);

        $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), ['text' => 'Daft Punk', 'words' => [], 'currentTime' => 3.0])->assertOk();
        $this->actingAs($otherPlayer)->postJson(route('rounds.track.check', [$round, $track]), ['text' => 'One More Time', 'words' => [], 'currentTime' => 3.0])->assertOk();

        $this->actingAs($player)->getJson(route('rounds.answers.mine', $round))
            ->assertOk()
            ->assertExactJson(['answers' => [(string) $track->id => [['id' => $artistAnswer->id, 'time' => 3.0, 'speedBonus' => true]]]]);
    }

    public function test_player_cannot_read_their_answers_of_a_password_room_they_have_not_joined(): void
    {
        [$round] = $this->createRoundWithArtistAndTitleAnswers();
        $round->room->update(['password' => 'secret']);

        $this->actingAs(User::factory()->create())
            ->getJson(route('rounds.answers.mine', $round))
            ->assertForbidden();
    }

    public function test_answer_is_rejected_before_the_track_has_started(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['current_track_started_at' => now()->addSeconds(1)]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 0.0,
        ]);

        $response->assertStatus(409);
        $response->assertJson(['error' => 'track_not_started']);
        Event::assertNotDispatched(NewScore::class);
    }

    public function test_answer_is_accepted_when_the_player_clock_is_slightly_ahead_of_the_start(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);
        $this->freezeTime();

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['current_track_started_at' => now()->addMilliseconds(100)]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 0.1,
        ]);

        $response->assertOk();
        $this->assertCount(1, $response->json('good_answers'));
    }

    public function test_answer_is_rejected_when_current_time_exceeds_room_track_duration(): void
    {
        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 45.0,
        ]);

        $response->assertStatus(400);
        $response->assertJson([
            'error' => 'invalid_time',
        ]);
    }

    public function test_answer_uses_current_room_track_duration_even_when_stale_track_cache_exists(): void
    {
        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers(trackDuration: 20);

        Cache::forever('track_'.$track->id.'_duration', 10);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 15.0,
        ]);

        $response->assertOk();
        $this->assertCount(1, $response->json('good_answers'));
    }

    public function test_check_accepts_track_id_when_round_tracks_store_string_ids(): void
    {
        Event::fake([NewScore::class, UserHasFoundAllTheAnswers::class]);

        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $round->update(['tracks' => [(string) $track->id]]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $track]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 3.0,
        ]);

        $response->assertOk();
        $this->assertCount(1, $response->json('good_answers'));
    }

    public function test_check_returns_conflict_when_track_is_not_current(): void
    {
        [$round, $track, $player] = $this->createRoundWithArtistAndTitleAnswers();
        $otherTrack = Track::create([
            'playlist_id' => $track->playlist_id,
            'user_id' => $track->user_id,
            'provider' => 'youtube',
            'provider_id' => 'other-track',
            'preview_url' => 'https://example.com/preview-other',
            'artwork_url' => 'https://example.com/artwork-other',
        ]);

        $response = $this->actingAs($player)->postJson(route('rounds.track.check', [$round, $otherTrack]), [
            'text' => 'Daft Punk',
            'words' => [],
            'currentTime' => 3.0,
        ]);

        $response->assertStatus(409);
        $response->assertJson(['error' => 'track_mismatch']);
    }

    /**
     * @return array{0: Round, 1: Track, 2: User, 3: TrackAnswer, 4: TrackAnswer}
     */
    private function createRoundWithArtistAndTitleAnswers(int $trackDuration = 30): array
    {
        $category = Category::create(['name' => 'Test Category']);
        $owner = User::factory()->create();
        $player = User::factory()->create();

        $room = Room::create([
            'name' => 'Test Room',
            'user_id' => $owner->id,
            'category_id' => $category->id,
            'is_public' => true,
            'is_featured' => false,
            'track_duration' => $trackDuration,
            'tracks_by_round' => 10,
        ]);

        $playlist = Playlist::create([
            'name' => 'Test Playlist',
            'user_id' => $owner->id,
        ]);

        $artistType = AnswerType::create(['name' => 'Artist']);
        $titleType = AnswerType::create(['name' => 'Title']);

        $track = Track::create([
            'playlist_id' => $playlist->id,
            'user_id' => $owner->id,
            'provider' => 'youtube',
            'provider_id' => 'test-track',
            'preview_url' => 'https://example.com/preview',
            'artwork_url' => 'https://example.com/artwork',
        ]);

        $artistAnswer = TrackAnswer::create([
            'track_id' => $track->id,
            'answer_type_id' => $artistType->id,
            'value' => 'Daft Punk',
            'score' => 5.0,
        ]);

        $titleAnswer = TrackAnswer::create([
            'track_id' => $track->id,
            'answer_type_id' => $titleType->id,
            'value' => 'One More Time',
            'score' => 5.0,
        ]);

        $round = Round::create([
            'room_id' => $room->id,
            'finished_at' => null,
            'is_playing' => true,
            'current' => 1,
            'tracks' => [$track->id],
        ]);

        Cache::forget(Track::answersCacheKey($track->id));

        $this->grantRoomParticipation($room, $player);

        return [$round, $track, $player, $artistAnswer, $titleAnswer];
    }
}
