<?php

namespace App\Console\Commands;

use App\Models\RoundStanding;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class WeeklyTopUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'topusers:weekly';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Cache the top 10 users of the last 7 days, and every player\'s weekly rank';

    public const RANKS_CACHE_KEY = 'weekly-user-ranks';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $weeklyScores = RoundStanding::query()
            ->join('rooms', 'round_standings.room_id', '=', 'rooms.id')
            ->where('rooms.is_public', true)
            ->where('round_standings.created_at', '>=', now()->subDays(7))
            ->selectRaw('round_standings.user_id, ROUND(SUM(round_standings.total_score), 1) as total_score')
            ->groupBy('round_standings.user_id')
            ->orderByDesc('total_score')
            ->pluck('total_score', 'user_id');

        $topUsers = User::query()
            ->whereIn('id', $weeklyScores->keys()->take(10))
            ->get(['id', 'name', 'photo_path', 'elo'])
            ->keyBy('id');

        $weeklyTopUsers = $weeklyScores
            ->take(10)
            ->map(fn (mixed $totalScore, int $userId) => [
                'user_id' => $userId,
                'total_score' => (float) $totalScore,
                'user' => ($user = $topUsers->get($userId)) ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'photo' => $user->photo,
                    'elo' => $user->elo,
                ] : null,
            ])
            ->values()
            ->all();

        $weeklyRanks = $weeklyScores
            ->keys()
            ->mapWithKeys(fn (int $userId, int $index) => [$userId => [
                'rank' => $index + 1,
                'total_score' => (float) $weeklyScores[$userId],
            ]])
            ->all();

        Cache::put('weekly-top-10-users', $weeklyTopUsers);
        Cache::put(self::RANKS_CACHE_KEY, $weeklyRanks);

        $this->info('Weekly top 10 users cached successfully');
    }
}
