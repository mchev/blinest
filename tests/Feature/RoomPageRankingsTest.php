<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Room;
use App\Models\Round;
use App\Models\User;
use App\Services\Rooms\RoomPageRankingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomPageRankingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_boards_show_the_top_ten_and_the_players_own_rank(): void
    {
        $room = $this->createRoom();
        $round = Round::query()->create(['room_id' => $room->id, 'is_playing' => false, 'current' => 0, 'tracks' => []]);
        $players = User::factory()->count(12)->create();

        foreach ($players as $index => $player) {
            $score = 100 - $index;
            $this->totalScore($room, $player, $score);
            DB::table('round_standings')->insert([
                'round_id' => $round->id, 'room_id' => $room->id, 'user_id' => $player->id, 'position' => $index + 1,
                'total_score' => $score, 'elo_before' => 1500, 'elo_after' => 1500, 'elo_change' => 0,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $rankings = app(RoomPageRankingsService::class)->forRoom($room, $players[11]);

        foreach (['week', 'room'] as $board) {
            $this->assertCount(10, $rankings[$board]['entries']);
            $this->assertSame($players[0]->id, $rankings[$board]['entries'][0]['user']['id']);
            $this->assertSame(['rank' => 12, 'total' => 89.0], $rankings[$board]['me']);
        }
    }

    public function test_players_beyond_the_cached_top_still_get_their_rank(): void
    {
        $room = $this->createRoom();

        foreach (User::factory()->count(55)->create() as $index => $player) {
            $this->totalScore($room, $player, 1000 - $index);
        }
        $late = User::factory()->create();
        $this->totalScore($room, $late, 5);

        $rankings = app(RoomPageRankingsService::class)->forRoom($room, $late);

        $this->assertSame(['rank' => 56, 'total' => 5.0], $rankings['room']['me']);
        $this->assertNull($rankings['week']['me']);
    }

    private function createRoom(): Room
    {
        return Room::create([
            'name' => 'Ranked room',
            'user_id' => User::factory()->create()->id,
            'category_id' => Category::create(['name' => 'Pop'])->id,
            'is_public' => true,
            'is_featured' => false,
            'track_duration' => 30,
            'tracks_by_round' => 10,
        ]);
    }

    private function totalScore(Room $room, User $player, float $score): void
    {
        DB::table('total_scores')->insert([
            'totalscorable_type' => User::class,
            'totalscorable_id' => $player->id,
            'room_id' => $room->id,
            'score' => $score,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
