<?php

namespace App\Http\Controllers;

use App\Events\NewScore;
use App\Events\TrackEnded;
use App\Events\UserHasFoundAllTheAnswers;
use App\Models\Round;
use App\Models\Score;
use App\Models\Track;
use App\Models\Vote;
use App\Services\Answers\AnswerMatcher;
use App\Services\Rooms\RoomParticipationService;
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

    public function check(Request $request, Round $round, Track $track)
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
        $duplicateAnswers = []; // Track duplicate answers to inform user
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
        $speedBonus = ($currentTime < ($trackDuration * 0.18));

        // Updates the words array
        $sanitized = sanitizeString($request->input('text'));

        // Check for hint command (!indice or !hint)
        $textLower = strtolower(trim($request->input('text')));
        if ($textLower === '!indice' || $textLower === '!hint') {
            if ($track->hint) {
                return response()->json([
                    'message' => [
                        'type' => 'hint',
                        'body' => $track->hint,
                    ],
                    'words' => $request->input('words', []),
                    'good_answers' => [],
                ]);
            } else {
                return response()->json([
                    'message' => [
                        'type' => 'bad',
                        'body' => __('No hint available'),
                    ],
                    'words' => $request->input('words', []),
                    'good_answers' => [],
                ]);
            }
        }

        $newWords = explode(' ', $sanitized);
        // Filtrer les chaînes vides et sanitiser les mots du client
        $newWords = array_filter($newWords, fn ($w) => ! empty(trim($w)));
        $clientWords = $request->input('words', []);
        // Sanitiser et filtrer les mots du client pour éviter les injections
        $clientWords = is_array($clientWords) ? array_filter(array_map('trim', $clientWords), fn ($w) => ! empty($w)) : [];
        $userWords = array_unique(array_merge($newWords, $clientWords));

        // Récupérer les answer_ids déjà trouvés depuis Redis (nouveau système)
        // Fallback vers scores DB pour compatibilité avec anciens rounds
        $roundScoreService = app(RoundScoreService::class);
        $alreadyFoundAnswersIds = $roundScoreService->getFoundAnswerIds($round->id, $user->id, $track->id);

        // Si Redis est vide, fallback vers scores DB (anciens rounds)
        if (empty($alreadyFoundAnswersIds)) {
            $alreadyFoundAnswersIds = $user->scores()
                ->where('round_id', $round->id)
                ->where('track_id', $track->id)
                ->pluck('answer_id')
                ->toArray();
        }

        $trackAnswers = app(TrackAnswerCacheService::class)->answersForTrack($track);

        $remainingAnswers = $trackAnswers->whereNotIn('id', $alreadyFoundAnswersIds)->all();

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

            $score = 0;

            if ($lineComplete) {
                $score = $answer->score;
                $goodAnswers[] = $answer;

                // Calculer l'ordre (premier, deuxième, troisième) AVANT d'ajouter la réponse
                // On compte combien de joueurs ont déjà trouvé cette réponse (sans nous)
                $roundScoreService = app(RoundScoreService::class);
                $playersWhoFoundAnswer = $roundScoreService->countPlayersWhoFoundAnswer($round->id, $track->id, $answer->id, $user->id);
                $order = $playersWhoFoundAnswer + 1; // +1 car on est le prochain

                // Only apply bonuses if the base score is greater than 0
                if ($answer->score > 0) {
                    if ($order < 4) {
                        $score += 0.5;
                    }

                    // Flamme - Bonus speed (18% of the room track duration)
                    // Only apply speed bonus if the base score is not 0
                    $actualSpeedBonus = false;
                    if ($speedBonus) {
                        $score += 0.5;
                        $actualSpeedBonus = true;
                    }
                } else {
                    // No bonuses for 0-point answers
                    $actualSpeedBonus = false;
                }

                // Vérifier atomiquement si cette réponse a déjà été trouvée
                // recordTrackDetails retourne false si la réponse existe déjà
                $wasNewAnswer = $roundScoreService->recordTrackDetails(
                    $round->id,
                    $user->id,
                    $track->id,
                    $currentTime,
                    null, // position sera calculée à la fin du round
                    $score,
                    $answer->id // answer_id pour recoupements
                );

                // Si la réponse existait déjà, l'ajouter aux doublons et continuer
                if (! $wasNewAnswer) {
                    $duplicateAnswers[] = $answer;

                    continue;
                }

                $answers[] = [
                    'id' => $answer->id,
                    'order' => $order,
                    'speedBonus' => $actualSpeedBonus,
                    'name' => $answer->type->name,
                    'value' => $answer->value, // Include original value with parentheses for display
                ];

                // Utiliser Redis pour les scores en temps réel (plus performant)
                // On ne crée plus de Score en DB pendant le round
                $roundScoreService->addScore($round->id, $user->id, $score);

                // Pour la compatibilité et les métriques, on peut encore créer un Score
                // mais seulement si nécessaire (pour les métriques de performance)
                // Pour l'instant, on stocke juste le total dans Redis
                // Les métriques détaillées seront calculées depuis Redis si nécessaire

            } elseif ($lineAlmost) {
                $almostAnswers = true;
            }
        }

        if (! empty($goodAnswers)) {
            // Récupérer le score total depuis Redis
            $roundScoreService = app(RoundScoreService::class);
            $totalScore = $roundScoreService->getUserScore($round->id, $user->id);

            // Compter toutes les réponses trouvées par l'utilisateur pour cette track (depuis Redis)
            $totalUserAnswers = $roundScoreService->countFoundAnswersForUser($round->id, $user->id, $track->id);
            $totalTrackAnswers = $trackAnswers->count();
            $message = $this->getMessage('good');

            // Broadcast score to everyone (only if we have new answers)
            if (! empty($answers)) {
                broadcast(new NewScore([
                    'room_id' => $round->room->id,
                    'user_id' => $user->id,
                    'track_id' => $track->id,
                    'answers' => $answers,
                    'total' => $totalScore,
                    'time' => $currentTime,
                ]));
            }

            // If user has found all the answers send the bubble to the player
            if ($totalUserAnswers === $totalTrackAnswers) {
                broadcast(new UserHasFoundAllTheAnswers($round->room, [
                    'name' => $user->name,
                    'id' => $user->id,
                    'photo' => $user->photo,
                    'time' => $currentTime,
                ]));
            }
        } elseif (! empty($duplicateAnswers)) {
            // Si toutes les réponses sont des doublons, informer l'utilisateur
            // mais ne pas retourner un message "bad" car les réponses étaient correctes
            $message = [
                'type' => 'good',
                'body' => __('You have already found these answers'),
            ];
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
