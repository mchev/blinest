<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\User;
use App\Services\RoomPresenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BannedOwnerRoomsTest extends TestCase
{
    use RefreshDatabase;

    private User $bannedOwner;

    private Room $bannedRoom;

    private Room $otherRoom;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->mock(RoomPresenceService::class, function ($mock): void {
            $mock->shouldReceive('getMemberCountsForRooms')->andReturn([]);
            $mock->shouldReceive('getMemberCount')->andReturn(0);
        });

        $this->bannedOwner = User::factory()->create();
        $this->bannedRoom = $this->communityRoom('Banned Owner Room', $this->bannedOwner);
        $this->otherRoom = $this->communityRoom('Other Room', User::factory()->create());

        $this->bannedOwner->ban(['comment' => 'Cheating']);
    }

    public function test_a_banned_players_rooms_leave_the_catalog_and_the_search(): void
    {
        $this->get(route('home', ['tab' => 'community']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('catalog_items.total', 1)
                ->where('catalog_items.data.0.name', 'Other Room'));

        $this->get(route('home', ['search' => 'Room']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('search_result', 1)
                ->where('search_result.0.name', 'Other Room'));
    }

    public function test_a_banned_players_room_cannot_be_opened_or_started(): void
    {
        $this->get(route('rooms.show', $this->bannedRoom))->assertNotFound();
        $this->get(route('rooms.guest-join', $this->bannedRoom))->assertNotFound();

        $this->actingAs(User::factory()->create(['is_administrator' => true]))
            ->post(route('rounds.start', $this->bannedRoom->id))
            ->assertNotFound();
    }

    public function test_administrators_still_open_a_banned_players_room(): void
    {
        $this->actingAs(User::factory()->create(['is_administrator' => true]))
            ->get(route('rooms.show', $this->bannedRoom))
            ->assertOk();
    }

    public function test_the_rooms_come_back_once_the_ban_has_expired(): void
    {
        $this->bannedOwner->unban();
        $this->bannedOwner->ban(['expired_at' => now()->subDay()]);

        $this->assertFalse($this->bannedRoom->hasBannedOwner());
        $this->assertTrue(Room::query()->withoutBannedOwner()->whereKey($this->bannedRoom->id)->exists());
    }

    private function communityRoom(string $name, User $owner): Room
    {
        $room = Room::create([
            'name' => $name,
            'user_id' => $owner->id,
            'category_id' => Category::firstOrCreate(['name' => 'Pop'])->id,
            'is_public' => false,
            'is_featured' => false,
            'track_duration' => 30,
            'tracks_by_round' => 10,
        ]);
        $room->moderators()->attach($owner);
        $room->playlists()->attach(Playlist::create(['name' => $name.' playlist', 'user_id' => $owner->id, 'is_public' => true]));

        return $room;
    }
}
