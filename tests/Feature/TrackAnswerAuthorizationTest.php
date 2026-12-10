<?php

namespace Tests\Feature;

use App\Models\AnswerType;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\TrackAnswer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackAnswerAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_rights_on_the_playlist_cannot_create_edit_or_delete_answers(): void
    {
        [$track, $answer] = $this->createTrackWithAnswer();
        $intruder = User::factory()->create();

        $this->actingAs($intruder)
            ->post(route('tracks.answers.store', $track), $this->answerPayload('Hacked'))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->put(route('tracks.answers.update', [$track, $answer]), $this->answerPayload('Hacked'))
            ->assertForbidden();

        $this->actingAs($intruder)
            ->delete(route('tracks.answers.delete', [$track, $answer]))
            ->assertForbidden();

        $this->assertDatabaseCount('track_answers', 1);
        $this->assertSame('Daft Punk', $answer->fresh()->value);
    }

    public function test_playlist_moderator_can_edit_answers(): void
    {
        [$track, $answer] = $this->createTrackWithAnswer();
        $moderator = User::factory()->create();
        $track->playlist->moderators()->attach($moderator->id);

        $this->actingAs($moderator)
            ->put(route('tracks.answers.update', [$track, $answer]), $this->answerPayload('Justice'))
            ->assertRedirect();

        $this->assertSame('Justice', $answer->fresh()->value);
    }

    public function test_answer_of_another_track_cannot_be_reached_through_an_owned_track(): void
    {
        [$ownedTrack] = $this->createTrackWithAnswer();
        [, $foreignAnswer] = $this->createTrackWithAnswer();

        $this->actingAs($ownedTrack->playlist->owner)
            ->delete(route('tracks.answers.delete', [$ownedTrack, $foreignAnswer]))
            ->assertNotFound();

        $this->assertModelExists($foreignAnswer);
    }

    /**
     * @return array{0: Track, 1: TrackAnswer}
     */
    private function createTrackWithAnswer(): array
    {
        $owner = User::factory()->create();
        $playlist = Playlist::create(['name' => 'Owned playlist', 'user_id' => $owner->id]);

        $track = Track::create([
            'playlist_id' => $playlist->id,
            'user_id' => $owner->id,
            'provider' => 'youtube',
            'provider_id' => fake()->uuid(),
            'preview_url' => 'https://example.com/preview',
            'artwork_url' => 'https://example.com/artwork',
        ]);

        $answer = TrackAnswer::create([
            'track_id' => $track->id,
            'answer_type_id' => AnswerType::firstOrCreate(['name' => 'Artist'])->id,
            'value' => 'Daft Punk',
            'score' => 5.0,
        ]);

        return [$track, $answer];
    }

    /**
     * @return array{answer_type_id: int, value: string, score: int}
     */
    private function answerPayload(string $value): array
    {
        return [
            'answer_type_id' => AnswerType::firstOrCreate(['name' => 'Artist'])->id,
            'value' => $value,
            'score' => 5,
        ];
    }
}
