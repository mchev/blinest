<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Services\Challenges\ChallengePlayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChallengePlayController extends Controller
{
    public function __construct(private ChallengePlayService $play) {}

    /**
     * Start (or resume) the attempt and serve the current question.
     */
    public function question(Request $request, Challenge $challenge): JsonResponse
    {
        $user = $request->user();
        $attempt = $this->attemptOf($challenge, $request);

        if ($attempt === null) {
            abort_unless($this->play->canPlay($challenge, $user), 403, __('This challenge can no longer be played.'));
            $attempt = $this->play->start($challenge, $user);
        }

        $attempt->setRelation('challenge', $challenge);

        if ($attempt->isFinished()) {
            return response()->json(['finished' => true, 'summary' => $this->play->summary($attempt, $user)]);
        }

        if ($challenge->isDuel() && $challenge->isExpired()) {
            abort(403, __('This challenge can no longer be played.'));
        }

        return response()->json(['finished' => false, 'question' => $this->play->currentQuestion($attempt)]);
    }

    public function answer(Request $request, Challenge $challenge): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'integer', 'min:0'],
            'choice' => ['present', 'nullable', 'integer', 'between:0,3'],
        ]);

        $attempt = $this->attemptOf($challenge, $request);
        abort_if($attempt === null, 404);
        $attempt->setRelation('challenge', $challenge);

        $reveal = $this->play->answer($attempt, (int) $validated['question'], $validated['choice'] ?? null);

        if ($reveal['finished']) {
            $reveal['summary'] = $this->play->summary($attempt->fresh(), $request->user());
        }

        return response()->json($reveal);
    }

    private function attemptOf(Challenge $challenge, Request $request): ?ChallengeAttempt
    {
        return ChallengeAttempt::query()
            ->where('challenge_id', $challenge->id)
            ->where('user_id', $request->user()->id)
            ->first();
    }
}
