<?php

namespace Tests\Feature;

use App\Models\AnswerType;
use App\Models\Playlist;
use App\Models\Track;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackAnswerOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_answers_follow_the_position_of_their_type_not_its_id(): void
    {
        $artist = AnswerType::create(['name' => 'Artist']);
        $entry = AnswerType::create(['name' => 'Entry']);
        $title = AnswerType::create(['name' => 'Title']);
        $videoGame = AnswerType::create(['name' => 'Video game']);
        $entry->update(['position' => $videoGame->position + 5]);

        $owner = User::factory()->create();
        $playlist = Playlist::create(['name' => 'Games', 'user_id' => $owner->id]);
        $track = Track::create([
            'playlist_id' => $playlist->id,
            'user_id' => $owner->id,
            'provider' => 'youtube',
            'provider_id' => 'ff8',
            'preview_url' => 'https://example.com/preview',
            'artwork_url' => 'https://example.com/artwork',
        ]);
        $track->answers()->createMany([
            ['answer_type_id' => $entry->id, 'value' => 'VIII'],
            ['answer_type_id' => $title->id, 'value' => 'Liberi Fatali'],
            ['answer_type_id' => $videoGame->id, 'value' => 'Final Fantasy'],
            ['answer_type_id' => $artist->id, 'value' => 'Nobuo Uematsu'],
        ]);

        $this->assertSame(['Nobuo Uematsu', 'Liberi Fatali', 'Final Fantasy', 'VIII'], $track->answers()->pluck('value')->all());
    }

    public function test_a_new_answer_type_is_placed_after_the_others(): void
    {
        $artist = AnswerType::create(['name' => 'Artist', 'position' => 50]);
        $year = AnswerType::create(['name' => 'Year']);

        $this->assertGreaterThan($artist->position, $year->position);
    }
}
