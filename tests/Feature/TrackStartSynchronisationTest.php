<?php

namespace Tests\Feature;

use App\Events\RoomPublicState;
use App\Events\TrackEnded;
use App\Events\TrackPlayed;
use App\Jobs\ProcessDeletedTrack;
use App\Jobs\ProcessTrackPlayed;
use App\Models\AnswerType;
use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\Round;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TrackStartSynchronisationTest extends TestCase
{
    use RefreshDatabase;

    private const TRACK_DURATION = 30;

    public function test_track_is_announced_ahead_and_ends_after_its_full_duration(): void
    {
        $this->freezeSecond();
        Queue::fake();
        Event::fake([TrackPlayed::class, RoomPublicState::class]);
        config(['blinest.track_start_lead_ms' => 1500]);

        $round = $this->createRound([$this->createTrack('youtube')->id]);

        $round->playNextTrack();

        $startsAt = now()->addMilliseconds(1500);
        $this->assertTrue($round->fresh()->current_track_started_at->equalTo($startsAt));
        Queue::assertPushed(ProcessTrackPlayed::class, fn (ProcessTrackPlayed $job): bool => $job->delay->equalTo($startsAt->copy()->addSeconds(self::TRACK_DURATION)));
        Event::assertDispatched(TrackPlayed::class, function (TrackPlayed $event) use ($startsAt): bool {
            $payload = $event->broadcastWith();

            return $payload['starts_in_ms'] === 1500 && $payload['starts_at'] === $startsAt->format('Y-m-d\TH:i:s.vP');
        });
    }

    public function test_track_played_payload_exposes_neither_room_password_nor_answers(): void
    {
        Queue::fake();
        Event::fake([TrackPlayed::class, RoomPublicState::class]);

        $round = $this->createRound([$this->createTrack('youtube')->id], password: 'room-secret');

        $round->playNextTrack();

        Event::assertDispatched(TrackPlayed::class, function (TrackPlayed $event): bool {
            $payload = json_encode($event->broadcastWith());

            return ! str_contains($payload, 'room-secret') && ! str_contains($payload, 'Daft Punk') && str_contains($payload, '"name":"Artist"');
        });
    }

    public function test_track_without_playable_audio_is_skipped(): void
    {
        Queue::fake();
        Event::fake([TrackPlayed::class, RoomPublicState::class]);
        Http::fake(['https://audio.example.com/*' => Http::response('', 404)]);

        $unplayable = $this->createTrack('spotify', previewUrl: 'https://audio.example.com/missing.mp3');
        $playable = $this->createTrack('youtube');
        $round = $this->createRound([$unplayable->id, $playable->id]);

        $round->playNextTrack();

        Queue::assertPushed(ProcessDeletedTrack::class);
        Event::assertDispatched(TrackPlayed::class, fn (TrackPlayed $event): bool => $event->track->is($playable));
        Event::assertDispatchedTimes(TrackPlayed::class, 1);
    }

    public function test_track_ended_does_not_reveal_an_upcoming_youtube_track(): void
    {
        $current = $this->createTrack('spotify', previewUrl: 'https://audio.example.com/current.mp3');
        $nextVideo = $this->createTrack('youtube', previewUrl: 'https://www.youtube.com/watch?v=secretVideo');
        $round = $this->createRound([$current->id, $nextVideo->id]);
        $round->update(['current' => 1]);

        $payload = (new TrackEnded($round->fresh()))->broadcastWith();

        $this->assertNull($payload['next_track_audio_url']);
        $this->assertNull($payload['next_track_id']);
        $this->assertStringNotContainsString('secretVideo', json_encode($payload));
    }

    public function test_track_ended_lets_players_preload_an_upcoming_audio_track(): void
    {
        $current = $this->createTrack('youtube');
        $nextAudio = $this->createTrack('spotify', previewUrl: 'https://audio.example.com/next.mp3');
        $round = $this->createRound([$current->id, $nextAudio->id]);
        $round->update(['current' => 1]);

        $payload = (new TrackEnded($round->fresh()))->broadcastWith();

        $this->assertSame('https://audio.example.com/next.mp3', $payload['next_track_audio_url']);
        $this->assertSame($nextAudio->id, $payload['next_track_id']);
    }

    public function test_server_time_is_returned_in_milliseconds(): void
    {
        $this->freezeTime();

        $this->getJson(route('api.time'))
            ->assertOk()
            ->assertExactJson(['now' => now()->getTimestampMs()]);
    }

    /**
     * @param  array<int, int>  $trackIds
     */
    private function createRound(array $trackIds, ?string $password = null): Round
    {
        $room = Room::create([
            'name' => 'Test Room',
            'user_id' => User::factory()->create()->id,
            'category_id' => Category::create(['name' => 'Test Category'])->id,
            'is_public' => true,
            'is_featured' => false,
            'password' => $password,
            'track_duration' => self::TRACK_DURATION,
            'pause_between_tracks' => 5,
            'tracks_by_round' => 10,
        ]);

        return Round::create([
            'room_id' => $room->id,
            'finished_at' => null,
            'is_playing' => true,
            'current' => 0,
            'tracks' => $trackIds,
        ]);
    }

    private function createTrack(string $provider, ?string $previewUrl = null): Track
    {
        $owner = User::factory()->create();

        $track = Track::create([
            'playlist_id' => Playlist::create(['name' => 'Test Playlist', 'user_id' => $owner->id])->id,
            'user_id' => $owner->id,
            'provider' => $provider,
            'provider_id' => fake()->unique()->uuid(),
            'preview_url' => $previewUrl ?? 'https://www.youtube.com/watch?v='.fake()->unique()->lexify('???????????'),
            'artwork_url' => 'https://example.com/artwork',
        ]);

        TrackAnswer::create([
            'track_id' => $track->id,
            'answer_type_id' => AnswerType::firstOrCreate(['name' => 'Artist'])->id,
            'value' => 'Daft Punk',
            'score' => 5.0,
        ]);

        return $track;
    }
}
