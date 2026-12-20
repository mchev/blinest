<?php

namespace App\Http\Controllers\Challenges;

use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Services\Challenges\ChallengePracticeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ChallengePracticeController extends Controller
{
    public function __construct(private ChallengePracticeService $practice) {}

    /**
     * Start (with restart) or resume a practice run and serve its current question.
     */
    public function question(Request $request, Challenge $challenge): JsonResponse
    {
        $this->authorizePractice($request, $challenge);

        return response()->json($this->practice->question($challenge, $request->user(), $request->boolean('restart')));
    }

    public function answer(Request $request, Challenge $challenge): JsonResponse
    {
        $this->authorizePractice($request, $challenge);

        $validated = $request->validate([
            'question' => ['required', 'integer', 'min:0'],
            'choice' => ['present', 'nullable', 'integer', 'between:0,3'],
        ]);

        return response()->json($this->practice->answer($challenge, $request->user(), (int) $validated['question'], $validated['choice'] ?? null));
    }

    private function authorizePractice(Request $request, Challenge $challenge): void
    {
        abort_unless($this->practice->canPractice($challenge, $request->user()), 403, __('Finish the challenge before replaying it for fun.'));
    }
}
