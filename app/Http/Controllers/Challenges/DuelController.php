<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Seo\ChallengeHead;
use App\Services\Challenges\ChallengePlayService;
use App\Services\Challenges\DuelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

class DuelController extends Controller
{
    public function __construct(
        private DuelService $duels,
        private ChallengePlayService $play,
        private ChallengeHead $head,
    ) {}

    public function store(Request $request): RedirectResponse
    {
        try {
            $duel = $this->duels->create($request->user());
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return to_route('duels.show', $duel);
    }

    public function rematch(Request $request, Challenge $challenge): RedirectResponse
    {
        $user = $request->user();
        abort_unless($challenge->isDuel() && $challenge->involves($user) && $challenge->resolved_at !== null, 403);

        $rival = $challenge->creator_id === $user->id ? $challenge->opponent : $challenge->creator;
        abort_if($rival === null, 404);

        try {
            $duel = $this->duels->create($user, $rival);
        } catch (RuntimeException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return to_route('duels.show', $duel);
    }

    public function show(Request $request, Challenge $challenge): Response
    {
        abort_unless($challenge->isDuel(), 404);

        $viewer = $request->user();
        $isRegisteredViewer = $viewer !== null && ! $viewer->isGuest();
        $this->head->applyDuel($challenge);

        $attempt = $isRegisteredViewer
            ? ChallengeAttempt::query()->where('challenge_id', $challenge->id)->where('user_id', $viewer->id)->first()?->setRelation('challenge', $challenge)
            : null;

        return Inertia::render('Challenges/Duel', [
            'duel' => $this->duels->present($challenge, $isRegisteredViewer ? $viewer : null),
            'total' => $challenge->questionCount(),
            'state' => match (true) {
                ! $isRegisteredViewer => 'needs_account',
                $attempt?->isFinished() => 'finished',
                ! $this->play->canPlay($challenge, $viewer) => 'closed',
                $attempt !== null => 'in_progress',
                default => 'ready',
            },
            'summary' => $attempt?->isFinished() ? $this->play->summary($attempt, $viewer) : null,
            'questionSeconds' => intdiv(ChallengePlayService::QUESTION_MS, 1000),
        ]);
    }
}
