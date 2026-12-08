<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\ChallengeAttempt;
use App\Seo\ChallengeHead;
use App\Services\Challenges\DailyChallengeService;
use App\Services\Challenges\DuelService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class ChallengeHubController extends Controller
{
    public function __construct(
        private DailyChallengeService $dailyChallenges,
        private DuelService $duels,
        private ChallengeHead $head,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canPlay = $user !== null && ! $user->isGuest();
        $this->head->applyHub();

        try {
            $today = $this->dailyChallenges->today();
        } catch (RuntimeException) {
            $today = null;
        }

        $myAttempt = $today && $canPlay
            ? ChallengeAttempt::query()->where('challenge_id', $today->id)->where('user_id', $user->id)->first()
            : null;

        return Inertia::render('Challenges/Index', [
            'daily' => $today ? [
                'date' => $today->play_date->toDateString(),
                'players' => $today->attempts()->whereNotNull('finished_at')->count(),
                'played' => $myAttempt?->isFinished() ?? false,
                'in_progress' => $myAttempt !== null && ! $myAttempt->isFinished(),
                'score' => $myAttempt?->isFinished() ? $myAttempt->score : null,
                'correct_count' => $myAttempt?->isFinished() ? $myAttempt->correct_count : null,
                'leaderboard' => $this->dailyChallenges->leaderboard($today, 5),
                'resets_at' => today()->addDay()->toIso8601String(),
            ] : null,
            'canPlay' => $canPlay,
            'streak' => $canPlay ? $this->dailyChallenges->streakFor($user) : 0,
            'duelRecord' => $canPlay ? $this->duels->recordFor($user) : ['wins' => 0, 'losses' => 0, 'draws' => 0],
            'duels' => $canPlay ? $this->duels->recentFor($user) : [],
        ]);
    }
}
