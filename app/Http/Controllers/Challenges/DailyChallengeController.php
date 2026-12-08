<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\ChallengeAttempt;
use App\Seo\ChallengeHead;
use App\Services\Challenges\ChallengePlayService;
use App\Services\Challenges\DailyChallengeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DailyChallengeController extends Controller
{
    public function __construct(
        private DailyChallengeService $dailyChallenges,
        private ChallengePlayService $play,
        private ChallengeHead $head,
    ) {}

    public function show(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        $this->head->applyDaily();

        try {
            $challenge = $this->dailyChallenges->today();
        } catch (RuntimeException $exception) {
            return to_route('challenges.index')->with('error', $exception->getMessage());
        }

        $attempt = ChallengeAttempt::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $user->id)
            ->first()
            ?->setRelation('challenge', $challenge);

        return Inertia::render('Challenges/Daily', [
            'challenge' => [
                'code' => $challenge->code,
                'date' => $challenge->play_date->toDateString(),
                'total' => $challenge->questionCount(),
                'players' => $challenge->attempts()->whereNotNull('finished_at')->count(),
                'resets_at' => today()->addDay()->toIso8601String(),
            ],
            'state' => match (true) {
                $attempt?->isFinished() => 'finished',
                $attempt !== null => 'in_progress',
                default => 'ready',
            },
            'streak' => $this->dailyChallenges->streakFor($user),
            'summary' => $attempt?->isFinished() ? $this->play->summary($attempt, $user) : null,
            'rules' => $this->rules(),
        ]);
    }

    /**
     * @return array{question_seconds: int, base: int, speed: int, combo_step: int, combo_max: int}
     */
    private function rules(): array
    {
        return [
            'question_seconds' => intdiv(ChallengePlayService::QUESTION_MS, 1000),
            'base' => ChallengePlayService::BASE_POINTS,
            'speed' => ChallengePlayService::SPEED_POINTS,
            'combo_step' => ChallengePlayService::COMBO_STEP_POINTS,
            'combo_max' => ChallengePlayService::COMBO_MAX_STEPS,
        ];
    }
}
