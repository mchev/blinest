<?php

namespace App\Models;

use App\Events\RoomPublicState;
use App\Events\RoundFinalizing;
use App\Events\TrackPaused;
use App\Events\TrackPlayed;
use App\Events\TrackResumed;
use App\Jobs\ProcessDeletedTrack;
use App\Jobs\ProcessRoundFinalization;
use App\Jobs\ProcessRoundFinished;
use App\Jobs\ProcessTrackEnded;
use App\Jobs\ProcessTrackPlayed;
use App\Services\RoundPlayerLevelService;
use App\Services\RoundScoreService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class Round extends Model
{
    use HasFactory;

    protected $fillable = [
        'current',
        'finished_at',
        'is_playing',
        'current_track_started_at',
        'has_player_levels',
        'player_level_answer_types',
    ];

    /**
     * Milliseconds are kept for current_track_started_at (the speed bonus depends on it);
     * second-precision columns simply round them.
     *
     * @var string
     */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected function casts(): array
    {
        return [
            'tracks' => 'object',
            'finished_at' => 'datetime',
            'current_track_started_at' => 'datetime',
            'has_player_levels' => 'boolean',
            'player_level_answer_types' => 'array',
        ];
    }

    public function pause()
    {
        $this->update(['is_playing' => false]);
        broadcast(new TrackPaused($this->room));
    }

    public function resume()
    {
        $this->update(['is_playing' => true]);
        broadcast(new TrackResumed($this->room));
    }

    public function stop()
    {
        DB::transaction(function () {
            $this->update([
                'is_playing' => false,
                'finished_at' => now(),
            ]);

            if ($this->room) {
                $this->room->update(['is_playing' => false]);
            }
        });

        // Relance une partie si la partie est terminée et que la partie suivante est autorisée
        ProcessRoundFinished::dispatch($this->room)
            ->delay(now()->addSeconds($this->room->pause_between_rounds));

        // Standings, ELO, total_scores puis RoundFinished broadcast (via job)
        ProcessRoundFinalization::dispatch($this)->afterCommit();

        broadcast(new RoundFinalizing($this));
        broadcast(new RoomPublicState($this->room));
    }

    public function playNextTrack()
    {
        // The round can be stopped manually
        if ($this->finished_at) {
            return;
        }

        // All tracks has been played
        if ($this->current >= count($this->tracks)) {
            $this->stop();

            return;
        }

        // Get next track ID and increment counter in single query
        $current = $this->current ?? 0;
        $trackId = $this->tracks[$current];
        $this->increment('current');

        // Eager load track with audio attribute
        $track = Track::with('answers.type')->find($trackId);

        if (! $track) {
            Log::error('Track not found', [
                'track_id' => $trackId,
                'round_id' => $this->id,
            ]);
            $this->playNextTrack();

            return;
        }

        if ($track->provider === 'youtube' || $track->provider === 'local') {
            $this->startTrack($track);

            return;
        }

        if (! $this->hasPlayableAudio($track)) {
            ProcessDeletedTrack::dispatch($track);
            $this->playNextTrack();

            return;
        }

        $this->startTrack($track);
    }

    /**
     * Announce the track slightly ahead of its start, so every player receives the event and loads
     * the audio in time: everyone hears the first note together, whatever their latency.
     */
    private function startTrack(Track $track): void
    {
        $startsAt = now()->addMilliseconds((int) config('blinest.track_start_lead_ms'));

        $this->update(['current_track_started_at' => $startsAt]);

        // Scheduled first: the round goes on even if a broadcast fails.
        ProcessTrackPlayed::dispatch($this, (int) $this->current)
            ->delay($startsAt->copy()->addSeconds($this->room->track_duration));

        broadcast(new TrackPlayed($this, $track));
        broadcast(new RoomPublicState($this->room));
    }

    /**
     * Seconds past the expected start of the next track before a round is considered stalled.
     */
    public const STALL_GRACE_SECONDS = 10;

    /**
     * The game runs on a chain of delayed jobs: one lost job (Redis restart, deploy, worker crash) would freeze
     * the round forever. Restart the missing step once the current track should long have ended.
     */
    public function recoverIfStalled(): bool
    {
        if (! $this->is_playing || $this->finished_at || ! $this->current_track_started_at) {
            return false;
        }

        $this->loadMissing('room');
        $trackNumber = (int) $this->current;
        $nextTrackWasDueAt = $this->current_track_started_at->copy()
            ->addSeconds($this->room->track_duration + $this->room->pause_between_tracks + self::STALL_GRACE_SECONDS);

        if (now()->lt($nextTrackWasDueAt)) {
            return false;
        }

        // Several players may join at once: a single recovery per track.
        if (! Cache::add("round:{$this->id}:track:{$trackNumber}:recovery", true, 60)) {
            return false;
        }

        $trackAlreadyEnded = Cache::has(self::trackEndedKey($this->id, $trackNumber));

        Log::warning('Stalled round recovered', [
            'round_id' => $this->id,
            'track_number' => $trackNumber,
            'step' => $trackAlreadyEnded ? 'next_track' : 'end_track',
        ]);

        $trackAlreadyEnded
            ? ProcessTrackEnded::dispatch($this, $trackNumber)
            : ProcessTrackPlayed::dispatch($this, $trackNumber);

        return true;
    }

    /**
     * Set once the track has been ended, so a duplicate job never ends it twice.
     */
    public static function trackEndedKey(int $roundId, int $trackNumber): string
    {
        return "round:{$roundId}:track:{$trackNumber}:ended";
    }

    /**
     * Only the first bytes are fetched: downloading the whole preview delayed every track.
     */
    private function hasPlayableAudio(Track $track): bool
    {
        $audioUrl = $track->audio;

        if (! $audioUrl) {
            Log::info('Missing audio URL for track', [
                'track_id' => $track->id,
                'round_id' => $this->id,
            ]);

            return false;
        }

        try {
            return Http::retry(2, 100, throw: false)
                ->timeout(3)
                ->withHeaders(['Range' => 'bytes=0-1023'])
                ->get($audioUrl)
                ->successful();
        } catch (ConnectionException) {
            return false;
        } catch (\Throwable $exception) {
            Log::warning('Could not check track audio', [
                'track_id' => $track->id,
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * What players need about the round: never the room model (its password, its live counters).
     *
     * @return array<string, mixed>
     */
    /**
     * When the first track of the next round should start, server time: the pause between rounds
     * after the end of this one, then the usual lead before a track. Null when nothing restarts on its own.
     */
    public function nextRoundStartsAt(): ?CarbonInterface
    {
        $this->loadMissing('room');

        if (! $this->room?->is_autostart) {
            return null;
        }

        return ($this->finished_at ?? now())->copy()
            ->addSeconds((int) $this->room->pause_between_rounds)
            ->addMilliseconds((int) config('blinest.track_start_lead_ms'));
    }

    public function broadcastPayload(): array
    {
        return [
            'id' => $this->id,
            'room_id' => $this->room_id,
            'user_id' => $this->user_id,
            'current' => $this->current,
            'tracks' => $this->tracks,
            'is_playing' => (bool) $this->is_playing,
            'finished_at' => $this->finished_at?->toIso8601String(),
            'current_track_started_at' => $this->current_track_started_at?->format('Y-m-d\TH:i:s.vP'),
            'has_player_levels' => (bool) $this->has_player_levels,
        ];
    }

    public function isPlaying()
    {
        return $this->is_playing;
    }

    public function userScore(User $user): float
    {
        // Si le round est en cours, utiliser Redis (plus performant)
        if ($this->is_playing && ! $this->finished_at) {
            $roundScoreService = app(RoundScoreService::class);

            return $roundScoreService->getUserScore($this->id, $user->id);
        }

        // Sinon, utiliser les standings (déjà agrégés)
        $standing = $this->standings()->where('user_id', $user->id)->first();

        return $standing ? (float) $standing->total_score : 0.0;
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scores(): HasMany
    {
        return $this->hasMany(Score::class);
    }

    public function usersPodium(): Collection
    {
        // Si le round est en cours, utiliser Redis (plus performant)
        if ($this->is_playing && ! $this->finished_at) {
            $roundScoreService = app(RoundScoreService::class);
            $podium = $roundScoreService->getPodium($this->id, 100);

            return $this->mapPodiumFromRedisScores($podium);
        }

        // Si le round est terminé mais que les standings n'existent pas encore,
        // utiliser Redis (le job ProcessRoundFinalization n'a peut-être pas encore terminé)
        if ($this->finished_at && ! $this->standings()->exists()) {
            $roundScoreService = app(RoundScoreService::class);
            $podium = $roundScoreService->getPodium($this->id, 100);

            if ($podium !== []) {
                return $this->mapPodiumFromRedisScores($podium);
            }

            return $this->podiumFromDatabaseScores();
        }

        // Sinon, utiliser les standings (déjà agrégés). Avec les niveaux, le podium suit les points du jeu.
        return $this->standings()
            ->select([
                'user_id',
                DB::raw('COALESCE(game_score, total_score) as total'),
                'team_id',
                'player_level',
            ])
            ->with('user.userLevel')
            ->orderByDesc('total')
            ->get();
    }

    public function teamsPodium(): Collection
    {
        // Si le round est en cours, utiliser Redis (plus performant)
        if ($this->is_playing && ! $this->finished_at) {
            $roundScoreService = app(RoundScoreService::class);
            $podium = $roundScoreService->getPodium($this->id, 100);

            // Convertir en format compatible avec l'ancien système
            $userIds = array_keys($podium);
            $users = User::whereIn('id', $userIds)->with('team')->get()->keyBy('id');

            // Grouper par équipe
            $teamsScores = [];
            foreach ($podium as $userId => $total) {
                $user = $users->get($userId);
                if ($user && $user->team) {
                    $teamId = $user->team->id;
                    if (! isset($teamsScores[$teamId])) {
                        $teamsScores[$teamId] = [
                            'team_id' => $teamId,
                            'total' => 0,
                            'team' => $user->team,
                        ];
                    }
                    $teamsScores[$teamId]['total'] += $total;
                }
            }

            return collect($teamsScores)->sortByDesc('total')->values();
        }

        // Si le round est terminé mais que les standings n'existent pas encore,
        // utiliser Redis (le job ProcessRoundFinalization n'a peut-être pas encore terminé)
        if ($this->finished_at && ! $this->standings()->exists()) {
            $roundScoreService = app(RoundScoreService::class);
            $podium = $roundScoreService->getPodium($this->id, 100);

            // Convertir en format compatible avec l'ancien système
            $userIds = array_keys($podium);
            $users = User::whereIn('id', $userIds)->with('team')->get()->keyBy('id');

            // Grouper par équipe
            $teamsScores = [];
            foreach ($podium as $userId => $total) {
                $user = $users->get($userId);
                if ($user && $user->team) {
                    $teamId = $user->team->id;
                    if (! isset($teamsScores[$teamId])) {
                        $teamsScores[$teamId] = [
                            'team_id' => $teamId,
                            'total' => 0,
                            'team' => $user->team,
                        ];
                    }
                    $teamsScores[$teamId]['total'] += $total;
                }
            }

            return collect($teamsScores)->sortByDesc('total')->values();
        }

        // Sinon, utiliser les standings (déjà agrégés)
        return $this->standings()
            ->whereNotNull('team_id')
            ->select([DB::raw('SUM(COALESCE(game_score, total_score)) as total'), 'team_id'])
            ->with('team')
            ->groupBy('team_id')
            ->orderByDesc('total')
            ->get();
    }

    public function standings(): HasMany
    {
        return $this->hasMany(RoundStanding::class);
    }

    /**
     * @param  array<int, float>  $podium
     */
    private function mapPodiumFromRedisScores(array $podium): Collection
    {
        if ($podium === []) {
            return collect();
        }

        $userIds = array_keys($podium);
        $users = User::whereIn('id', $userIds)->with('userLevel', 'team')->get()->keyBy('id');
        $playerLevels = $this->has_player_levels ? app(RoundPlayerLevelService::class)->playerLevels($this->id) : [];

        return collect($podium)->map(function ($total, $userId) use ($users, $playerLevels) {
            $user = $users->get($userId);

            return (object) [
                'user_id' => $userId,
                'total' => $total,
                'team_id' => $user?->team?->id,
                'user' => $user,
                'player_level' => $playerLevels[$userId] ?? null,
            ];
        })->values();
    }

    private function podiumFromDatabaseScores(): Collection
    {
        return $this->scores()
            ->select([
                'user_id',
                DB::raw('SUM(score) as total'),
                'team_id',
            ])
            ->with('user.userLevel')
            ->groupBy('user_id', 'team_id')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => (object) [
                'user_id' => $row->user_id,
                'total' => (float) $row->total,
                'team_id' => $row->team_id,
                'user' => $row->user,
            ])
            ->values();
    }
}
