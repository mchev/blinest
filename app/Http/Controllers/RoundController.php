<?php

namespace App\Http\Controllers;

use App\Events\NewScore;
use App\Events\TrackEnded;
use App\Models\Round;
use App\Models\Score;
use App\Models\Track;
use App\Models\User;
use App\Models\Vote;
use App\Services\Answers\AnswerMatcher;
use App\Services\Answers\RoundAnswerRecorder;
use App\Services\Rooms\RoomParticipationService;
use App\Services\RoundPlayerLevelService;
use App\Services\RoundScoreService;
use App\Services\Tracks\TrackAnswerCacheService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RoundController extends Controller
{
    /**
     * Slack granted to the client clock over the server clock (broadcast latency,
     * audio loading, second-precision start timestamp).
     */
    private const CLIENT_CLOCK_TOLERANCE_SECONDS = 3;

    public function pause(Round $round)
    {
        (Auth::user()->hasRoomControl($round->room))
            ? $round->pause()
            : abort(403, __('Unauthorized action'));
    }

    public function resume(Round $round)
    {
        (Auth::user()->hasRoomControl($round->room))
            ? $round->resume()
            : abort(403, __('Unauthorized action'));
    }

    public function stop(Round $round)
    {
        if (Auth::user()->hasRoomControl($round->room)) {
            $round->stop();
            broadcast(new TrackEnded($round));
        } else {
            abort(403, __('Unauthorized action'));
        }
    }

    public function getMessage(string $type): array
    {
        return [
            'type' => $type,
            'body' => __('messages.'.$type)[array_rand(__('messages.'.$type))],
        ];
    }

    public function check(Request $request, Round $round, Track $track, RoundAnswerRecorder $answerRecorder)
    {
        $this->ensureRoundParticipant($round);

        if ($round->finished_at || ! $this->isCurrentTrack($round, $track)) {
            $error = $round->finished_at ? 'round_ended' : 'track_mismatch';

            return response()->json(['error' => $error], 409);
        }

        // Nobody can have heard the track yet: such an answer is a guess (or a cheat), not a reflex.
        if ($this->trackHasNotStartedYet($round)) {
            return response()->json(['error' => 'track_not_started'], 409);
        }

        // Validate
        $request->validate([
            'text' => 'required|string|min:1|max:255',
            'words' => 'nullable|array',
            'currentTime' => 'required|numeric|min:0',
        ]);

        $user = $request->user();
        $goodAnswers = [];
        $answers = [];
        $almostAnswers = false;
        $trackDuration = $round->room->track_duration;

        // Security: Validate currentTime is within reasonable bounds
        // Allow tolerance for network/processing delays and fast input buffering
        $currentTime = (float) $request->input('currentTime');
        $maxAllowedTime = $trackDuration + 8;

        if ($currentTime < 0 || $currentTime > $maxAllowedTime) {
            return response()->json([
                'error' => 'invalid_time',
                'message' => __('Answer window closed'),
            ], 400);
        }

        $currentTime = $this->effectiveAnswerTime($round, $currentTime);

        // Updates the words array
        $sanitized = sanitizeString($request->input('text'));

        // Check for hint command (!indice or !hint)
        $textLower = strtolower(trim($request->input('text')));
        if ($textLower === '!indice' || $textLower === '!hint') {
            return response()->json([
                'message' => $this->hintMessage($round, $track),
                'words' => $request->input('words', []),
                'good_answers' => [],
            ]);
        }

        $newWords = explode(' ', $sanitized);
        // Filtrer les chaînes vides et sanitiser les mots du client
        $newWords = array_filter($newWords, fn ($w) => ! empty(trim($w)));
        $clientWords = $request->input('words', []);
        // Sanitiser et filtrer les mots du client pour éviter les injections
        $clientWords = is_array($clientWords) ? array_filter(array_map('trim', $clientWords), fn ($w) => ! empty($w)) : [];
        $userWords = array_unique(array_merge($newWords, $clientWords));

        $alreadyFoundAnswersIds = $this->foundAnswerIds($round, $user, $track);
        $triedAnswerIds = $round->has_player_levels ? app(RoundPlayerLevelService::class)->triedAnswerIds($round->id, $user->id, $track->id) : [];
        $trackAnswers = app(TrackAnswerCacheService::class)->answersForTrack($track);
        $remainingAnswers = $trackAnswers->whereNotIn('id', [...$alreadyFoundAnswersIds, ...$triedAnswerIds])->all();

        $matcher = app(AnswerMatcher::class);

        foreach ($remainingAnswers as $answer) {
            if ($matcher->needsContext($answer)) {
                $lineComplete = $matcher->guessContainsContext($sanitized, $answer, $trackAnswers);
                $lineAlmost = false;
            } else {
                $match = $matcher->evaluate($sanitized, $userWords, $answer);
                $lineComplete = $match['complete'];
                $lineAlmost = $match['almost'];
            }

            if ($lineComplete) {
                $goodAnswers[] = $answer;

                $recorded = $answerRecorder->record($round, $user, $track, $answer, $currentTime);

                if ($recorded !== null) {
                    $answers[] = $recorded;
                }
            } elseif ($lineAlmost) {
                $almostAnswers = true;
            }
        }

        $answerRecorder->announce($round, $user, $track, $answers, $currentTime, $trackAnswers->count());

        if (! empty($goodAnswers)) {
            $message = $this->getMessage('good');
        } elseif ($almostAnswers) {
            $message = $this->getMessage('almost');
        } else {
            $message = $this->getMessage('bad');
        }

        return response()->json([
            'words' => $userWords,
            'good_answers' => $goodAnswers,
            'message' => $message,
        ], 200);
    }

    /**
     * Rounds with player levels: the assists of the player's level on the current track, those shown so far included.
     */
    public function assists(Request $request, Round $round, Track $track, RoundPlayerLevelService $levels): JsonResponse
    {
        if ($error = $this->playerLevelTrackError($round, $track)) {
            return $error;
        }

        $user = $request->user();

        return response()->json($levels->assists(
            $round,
            $user,
            $track,
            $this->serverElapsedTime($round),
            $this->foundAnswerIds($round, $user, $track),
        ));
    }

    /**
     * Rounds with player levels: opens the multiple choice of one answer, for the levels that have one,
     * while its first letters have not shown yet.
     */
    public function openChoices(Request $request, Round $round, Track $track, RoundPlayerLevelService $levels): JsonResponse
    {
        if ($error = $this->playerLevelTrackError($round, $track)) {
            return $error;
        }

        $user = $request->user();

        if (! $levels->playerLevel($round, $user)->hasChoices()) {
            return response()->json(['error' => 'choices_unavailable'], 403);
        }

        $validated = $request->validate(['answer_id' => 'required|integer']);

        $choices = $levels->openChoices($round, $user, $track, (int) $validated['answer_id'], $this->serverElapsedTime($round), $this->foundAnswerIds($round, $user, $track));

        if ($choices === null) {
            return response()->json(['error' => 'choices_unavailable'], 409);
        }

        return response()->json(['choices' => $choices]);
    }

    /**
     * Rounds with player levels: one try per answer in the multiple choice.
     */
    public function choose(Request $request, Round $round, Track $track, RoundPlayerLevelService $levels, RoundAnswerRecorder $answerRecorder): JsonResponse
    {
        if ($error = $this->playerLevelTrackError($round, $track)) {
            return $error;
        }

        $validated = $request->validate([
            'answer_id' => 'required|integer',
            'option' => 'required|string|max:255',
            'currentTime' => 'required|numeric|min:0',
        ]);

        $user = $request->user();
        $outcome = $levels->choose($round, $user, $track, (int) $validated['answer_id'], $validated['option']);

        if ($outcome === 'invalid') {
            return response()->json(['error' => 'choice_invalid'], 422);
        }

        if ($outcome === 'wrong') {
            return response()->json(['good_answers' => [], 'message' => $this->getMessage('bad')]);
        }

        $trackAnswers = app(TrackAnswerCacheService::class)->answersForTrack($track);
        $answer = $trackAnswers->firstWhere('id', (int) $validated['answer_id']);

        if ($answer === null) {
            return response()->json(['error' => 'choice_invalid'], 422);
        }

        $time = $this->effectiveAnswerTime($round, (float) $validated['currentTime']);
        $recorded = $answerRecorder->record($round, $user, $track, $answer, $time, fromChoices: true);

        $answerRecorder->announce($round, $user, $track, $recorded ? [$recorded] : [], $time, $trackAnswers->count());

        return response()->json([
            'good_answers' => [$answer],
            'message' => $this->getMessage('good'),
        ]);
    }

    private function playerLevelTrackError(Round $round, Track $track): ?JsonResponse
    {
        $this->ensureRoundParticipant($round);

        if (! $round->has_player_levels) {
            return response()->json(['error' => 'no_player_levels'], 404);
        }

        if ($round->finished_at || ! $this->isCurrentTrack($round, $track)) {
            return response()->json(['error' => $round->finished_at ? 'round_ended' : 'track_mismatch'], 409);
        }

        if ($this->trackHasNotStartedYet($round)) {
            return response()->json(['error' => 'track_not_started'], 409);
        }

        return null;
    }

    private function serverElapsedTime(Round $round): float
    {
        return $round->current_track_started_at
            ? max(0.0, (float) $round->current_track_started_at->diffInSeconds(now()))
            : 0.0;
    }

    /**
     * With player levels, the hint comes on its own when the player's level gives it.
     *
     * @return array{type: string, body: string}
     */
    private function hintMessage(Round $round, Track $track): array
    {
        if ($round->has_player_levels) {
            return ['type' => 'bad', 'body' => __('In this room, the hint shows up on its own when your level gives it')];
        }

        return $track->hint
            ? ['type' => 'hint', 'body' => $track->hint]
            : ['type' => 'bad', 'body' => __('No hint available')];
    }

    /**
     * @return list<int>
     */
    private function foundAnswerIds(Round $round, User $user, Track $track): array
    {
        $roundScoreService = app(RoundScoreService::class);
        $foundAnswerIds = $roundScoreService->getFoundAnswerIds($round->id, $user->id, $track->id);

        // Older rounds kept their answers in the database
        if (empty($foundAnswerIds)) {
            $foundAnswerIds = $user->scores()
                ->where('round_id', $round->id)
                ->where('track_id', $track->id)
                ->pluck('answer_id')
                ->toArray();
        }

        return array_map('intval', $foundAnswerIds);
    }

    private function ensureRoundParticipant(Round $round): void
    {
        $round->loadMissing('room');
        app(RoomParticipationService::class)->ensureCanParticipate($round->room);
    }

    /**
     * The client clock can be frozen by pausing the audio (e.g. media keys), so it is
     * never trusted to be earlier than the time really elapsed since the track started.
     */
    private function effectiveAnswerTime(Round $round, float $clientTime): float
    {
        if (! $round->current_track_started_at) {
            return $clientTime;
        }

        $serverElapsed = $round->current_track_started_at->diffInSeconds(now());

        return max($clientTime, $serverElapsed - self::CLIENT_CLOCK_TOLERANCE_SECONDS);
    }

    private function trackHasNotStartedYet(Round $round): bool
    {
        if (! $round->current_track_started_at) {
            return false;
        }

        $tolerance = (int) config('blinest.early_answer_tolerance_ms');

        return now()->addMilliseconds($tolerance)->lt($round->current_track_started_at);
    }

    private function isCurrentTrack(Round $round, Track $track): bool
    {
        $tracks = (array) $round->tracks;
        $index = (int) $round->current - 1;

        if ($index < 0 || ! array_key_exists($index, $tracks)) {
            return false;
        }

        return (int) $tracks[$index] === (int) $track->id;
    }

    /**
     * Enregistre qu'un joueur a écouté une track (même sans trouver de réponse)
     * Utilise Redis pour éviter les écritures DB pendant le round
     */
    public function trackListened(Request $request, Round $round, Track $track)
    {
        $user = $request->user();
        $this->ensureRoundParticipant($round);

        // Vérifier que la track fait partie du round
        $tracks = (array) $round->tracks;
        if (! in_array($track->id, $tracks)) {
            return response()->json(['error' => 'Track not in round'], 400);
        }

        // Vérifier que le round est en cours
        if ($round->finished_at) {
            return response()->json(['error' => 'Round is finished'], 400);
        }

        // Enregistrer dans Redis (plus performant que DB)
        // On enregistre juste que la track a été écoutée (sans score si pas de réponse trouvée)
        $roundScoreService = app(RoundScoreService::class);
        $roundScoreService->recordTrackDetails($round->id, $user->id, $track->id);

        return response()->json(['success' => true], 200);
    }

    /**
     * Récupère tous les scores d'un round depuis Redis
     */
    public function scores(Round $round)
    {
        $this->ensureRoundParticipant($round);

        $roundScoreService = app(RoundScoreService::class);
        $scores = $roundScoreService->getAllScores($round->id);

        return response()->json(['scores' => $scores], 200);
    }

    /**
     * The answers the player found on each track of the round, so the played tracks history survives a reload.
     * The speed bonus follows the same rule as check(); the finding order is only known live (NewScore).
     */
    public function myAnswers(Request $request, Round $round): JsonResponse
    {
        $this->ensureRoundParticipant($round);

        $speedBonusLimit = $round->room->track_duration * 0.18;
        $answersByTrack = [];

        foreach (app(RoundScoreService::class)->getTracksHistory($round->id, $request->user()->id) as $entry) {
            if (! isset($entry['answer_id'], $entry['track_id'])) {
                continue;
            }

            $time = isset($entry['response_time']) ? round((float) $entry['response_time'], 1) : null;

            $answersByTrack[(int) $entry['track_id']][] = [
                'id' => (int) $entry['answer_id'],
                'time' => $time,
                'speedBonus' => $time !== null && (float) ($entry['score'] ?? 0) > 0 && $time < $speedBonusLimit,
            ];
        }

        return response()->json(['answers' => (object) $answersByTrack]);
    }

    /**
     * The player's votes on this round's tracks: the TrackEnded broadcast is the same for everyone and cannot carry them.
     */
    public function votes(Request $request, Round $round): JsonResponse
    {
        $this->ensureRoundParticipant($round);

        $trackIds = array_map('intval', array_values((array) ($round->tracks ?? [])));

        $votes = Vote::query()
            ->where('user_id', $request->user()->id)
            ->where('votable_type', (new Track)->getMorphClass())
            ->whereIn('votable_id', $trackIds)
            ->pluck('votes', 'votable_id')
            ->map(fn ($vote) => (int) $vote <=> 0);

        return response()->json(['votes' => (object) $votes->all()]);
    }
}
