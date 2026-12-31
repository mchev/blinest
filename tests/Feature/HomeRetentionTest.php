<?php

namespace Tests\Feature;

use App\Console\Commands\WeeklyTopUsers;
use App\Models\Category;
use App\Models\Room;
use App\Models\Round;
use App\Models\RoundStanding;
use App\Models\User;
use App\Services\RoomPresenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeRetentionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        $this->mock(RoomPresenceService::class, function ($mock): void {
            $mock->shouldReceive('getMemberCountsForRooms')->andReturn([]);
        });
    }

    public function test_home_lists_the_rooms_the_player_played_last_most_recent_first(): void
    {
        $player = User::factory()->create();
        $olderRoom = $this->room('Older Room');
        $latestRoom = $this->room('Latest Room');
        $deletedRoom = $this->room('Deleted Room');

        $this->standing($olderRoom, $player, score: 10, playedAt: now()->subDays(3));
        $this->standing($latestRoom, $player, score: 10, playedAt: now()->subHour());
        $this->standing($deletedRoom, $player, score: 10, playedAt: now());
        $deletedRoom->delete();

        $this->actingAs($player)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recent_rooms', 2)
                ->where('recent_rooms.0.name', 'Latest Room')
                ->where('recent_rooms.1.name', 'Older Room'));
    }

    public function test_visitors_get_no_recent_rooms(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('recent_rooms', []));
    }

    public function test_home_gives_the_player_their_weekly_rank(): void
    {
        $room = $this->room('Pop Room');
        $leader = User::factory()->create();
        $player = User::factory()->create();

        $this->standing($room, $leader, score: 90, playedAt: now()->subDay());
        $this->standing($room, $player, score: 40, playedAt: now()->subDay());
        $this->standing($room, $player, score: 500, playedAt: now()->subDays(10));

        $this->artisan('topusers:weekly')->assertSuccessful();

        $this->assertSame(['rank' => 2, 'total_score' => 40.0], Cache::get(WeeklyTopUsers::RANKS_CACHE_KEY)[$player->id]);

        $this->actingAs($player)
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('weekly_rank.rank', 2)
                ->where('weekly_top_users.0.user.id', $leader->id));
    }

    private function room(string $name): Room
    {
        return Room::create([
            'name' => $name,
            'user_id' => User::factory()->create()->id,
            'category_id' => Category::firstOrCreate(['name' => 'Pop'])->id,
            'is_public' => true,
            'is_featured' => false,
            'track_duration' => 30,
            'tracks_by_round' => 10,
        ]);
    }

    private function standing(Room $room, User $player, float $score, mixed $playedAt): void
    {
        $round = Round::create([
            'room_id' => $room->id,
            'finished_at' => $playedAt,
            'is_playing' => false,
            'current' => 0,
            'tracks' => [1],
        ]);

        $standing = RoundStanding::create([
            'round_id' => $round->id,
            'room_id' => $room->id,
            'user_id' => $player->id,
            'position' => 1,
            'total_score' => $score,
            'elo_before' => 1500,
            'elo_after' => 1500,
            'elo_change' => 0,
            'is_elo_counted' => false,
            'average_response_time' => 3.0,
            'win_streak' => 0,
        ]);

        $standing->forceFill(['created_at' => $playedAt])->save();
    }
}
