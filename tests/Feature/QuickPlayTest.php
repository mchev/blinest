<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Room;
use App\Models\User;
use App\Services\RoomPresenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class QuickPlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_quick_play_sends_the_player_to_the_busiest_official_room(): void
    {
        $featured = $this->officialRoom('Featured Room', isFeatured: true);
        $busy = $this->officialRoom('Busy Room');

        $this->presenceCounts([$featured->id => 0, $busy->id => 7]);

        $this->get(route('rooms.quick-play'))
            ->assertRedirect(route('rooms.show', $busy));
    }

    public function test_quick_play_falls_back_to_the_featured_room_when_nobody_plays(): void
    {
        $this->officialRoom('Quiet Room');
        $featured = $this->officialRoom('Featured Room', isFeatured: true);

        $this->presenceCounts([]);

        $this->get(route('rooms.quick-play'))
            ->assertRedirect(route('rooms.show', $featured));
    }

    public function test_quick_play_returns_home_when_there_is_no_official_room(): void
    {
        $this->presenceCounts([]);

        $this->get(route('rooms.quick-play'))
            ->assertRedirect(route('home'));
    }

    private function officialRoom(string $name, bool $isFeatured = false): Room
    {
        return Room::create([
            'name' => $name,
            'user_id' => User::factory()->create()->id,
            'category_id' => Category::firstOrCreate(['name' => 'Pop'])->id,
            'is_public' => true,
            'is_featured' => $isFeatured,
            'track_duration' => 30,
            'tracks_by_round' => 10,
        ]);
    }

    /**
     * @param  array<int, int>  $counts
     */
    private function presenceCounts(array $counts): void
    {
        $this->mock(RoomPresenceService::class, function ($mock) use ($counts): void {
            $mock->shouldReceive('getMemberCountsForRooms')->andReturn($counts);
        });
    }
}
