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

    public function test_rooms_with_player_levels_rank_each_level_on_its_game_points(): void
    {
        $room = $this->createRoom(['has_player_levels' => true]);
        $round = Round::query()->create(['room_id' => $room->id, 'is_playing' => false, 'current' => 0, 'tracks' => [], 'has_player_levels' => true]);
        [$easyPlayer, $otherEasyPlayer, $expert] = User::factory()->count(3)->create();

        foreach ([[$easyPlayer, 0, 2, 9], [$otherEasyPlayer, 0, 4, 5], [$expert, 3, 8, 3]] as [$player, $level, $rawScore, $gameScore]) {
            DB::table('round_standings')->insert([
                'round_id' => $round->id, 'room_id' => $room->id, 'user_id' => $player->id, 'position' => 1,
                'total_score' => $rawScore, 'game_score' => $gameScore, 'player_level' => $level,
                'elo_before' => 1500, 'elo_after' => 1500, 'elo_change' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $rankings = app(RoomPageRankingsService::class)->forRoom($room, $otherEasyPlayer);

        $this->assertSame([$expert->id, $otherEasyPlayer->id, $easyPlayer->id], array_column(array_column($rankings['week']['entries'], 'user'), 'id'));
        $this->assertSame([$easyPlayer->id, $otherEasyPlayer->id], array_column(array_column($rankings['levels'][0]['entries'], 'user'), 'id'));
        $this->assertSame(['rank' => 2, 'total' => 5.0], $rankings['levels'][0]['me']);
        $this->assertSame([], $rankings['levels'][1]['entries']);
        $this->assertSame([], app(RoomPageRankingsService::class)->forRoom($this->createRoom(), $expert)['levels']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRoom(array $attributes = []): Room
    {
        return Room::create([
            ...$attributes,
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
