<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\Track;
use App\Models\User;
use App\Services\Rooms\RoundTrackPicker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RoundTrackPickerTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Playlist $playlist;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->playlist = Playlist::create(['name' => 'Playlist', 'user_id' => $this->owner->id]);
    }

    public function test_random_room_plays_every_track_once_before_any_repeat(): void
    {
        $room = $this->createRoom(isRandom: true, tracksByRound: 5);
        $trackIds = $this->createTracks(20);

        $playedIds = [];
        for ($round = 0; $round < 4; $round++) {
            $playedIds = [...$playedIds, ...$this->picker()->pick($room)];
        }

        $this->assertEqualsCanonicalizing($trackIds, $playedIds);
    }

    public function test_new_cycle_never_replays_tracks_from_the_previous_round(): void
    {
        $room = $this->createRoom(isRandom: true, tracksByRound: 3);
        $this->createTracks(7);

        $previousRound = $this->picker()->pick($room);
        for ($round = 0; $round < 30; $round++) {
            $currentRound = $this->picker()->pick($room);

            $this->assertCount(3, $currentRound);
            $this->assertCount(3, array_unique($currentRound));
            $this->assertSame([], array_intersect($previousRound, $currentRound));

            $previousRound = $currentRound;
        }
    }

    public function test_added_tracks_join_the_current_cycle_and_deleted_tracks_are_never_picked(): void
    {
        $room = $this->createRoom(isRandom: true, tracksByRound: 3);
        $trackIds = $this->createTracks(6);

        $firstRound = $this->picker()->pick($room);
        $unplayedIds = array_values(array_diff($trackIds, $firstRound));

        Track::whereKey($unplayedIds[0])->delete();
        [$addedTrackId] = $this->createTracks(1);

        $this->assertEqualsCanonicalizing(
            [$unplayedIds[1], $unplayedIds[2], $addedTrackId],
            $this->picker()->pick($room),
        );
    }

    public function test_ordered_room_advances_through_tracks_and_wraps_around(): void
    {
        $room = $this->createRoom(isRandom: false, tracksByRound: 2);
        [$first, $second, $third, $fourth, $fifth] = $this->createTracks(5);

        $this->assertSame([$first, $second], $this->picker()->pick($room));
        $this->assertSame([$third, $fourth], $this->picker()->pick($room));
        $this->assertSame([$fifth, $first], $this->picker()->pick($room));
    }

    public function test_room_with_fewer_tracks_than_a_round_returns_all_of_them(): void
    {
        $room = $this->createRoom(isRandom: true, tracksByRound: 10);
        $trackIds = $this->createTracks(4);

        $this->assertEqualsCanonicalizing($trackIds, $this->picker()->pick($room));
        $this->assertEqualsCanonicalizing($trackIds, $this->picker()->pick($room));
    }

    public function test_room_without_tracks_returns_nothing(): void
    {
        $room = $this->createRoom(isRandom: true, tracksByRound: 10);

        $this->assertSame([], $this->picker()->pick($room));
    }

    private function picker(): RoundTrackPicker
    {
        return app(RoundTrackPicker::class);
    }

    private function createRoom(bool $isRandom, int $tracksByRound): Room
    {
        $room = Room::create([
            'name' => 'Room',
            'user_id' => $this->owner->id,
            'category_id' => Category::create(['name' => 'Category'])->id,
            'is_public' => true,
            'is_featured' => false,
            'is_playing' => false,
            'is_autostart' => false,
            'track_duration' => 30,
            'is_random' => $isRandom,
            'tracks_by_round' => $tracksByRound,
        ]);
        $room->playlists()->attach($this->playlist);

        return $room;
    }

    /**
     * @return list<int>
     */
    private function createTracks(int $count): array
    {
        return collect(range(1, $count))
            ->map(fn (): int => Track::create([
                'playlist_id' => $this->playlist->id,
                'user_id' => $this->owner->id,
                'provider' => 'youtube',
                'provider_id' => fake()->unique()->uuid(),
                'preview_url' => fake()->url(),
                'artwork_url' => fake()->url(),
            ])->id)
            ->all();
    }
}
