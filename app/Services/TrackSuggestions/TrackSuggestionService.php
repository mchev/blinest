<?php

namespace App\Services\TrackSuggestions;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionSource;
use App\Enums\TrackSuggestionStatus;
use App\Models\Playlist;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Notifications\TrackSuggestionAccepted;
use App\Notifications\TrackSuggestionDeclined;
use App\Services\DTO\CatalogTrack;
use App\Services\MusicProviders\DeezerCatalog;
use App\Services\MusicProviders\Exceptions\ProviderException;
use App\Services\Playlists\PlaylistTrackService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Lifecycle of a track suggestion: matching against the catalogue, deduplication, auto-acceptance and review.
 */
class TrackSuggestionService
{
    public function __construct(
        private DeezerCatalog $catalog,
        private CatalogTrackResolver $resolver,
        private TrackMatcher $matcher,
        private PlaylistTrackIndex $trackIndex,
        private AutoAcceptPolicy $autoAcceptPolicy,
        private PlaylistTrackService $playlistTracks,
        private SuggestionReviewNotifier $reviewNotifier,
    ) {}

    /**
     * Matches a pending suggestion with the catalogue, then dedupes it and accepts it or queues it for review.
     *
     * @throws ProviderException when Deezer is unavailable (the job retries later)
     */
    public function process(TrackSuggestion $suggestion): void
    {
        if ($suggestion->status !== TrackSuggestionStatus::Pending) {
            return;
        }

        if ($suggestion->kind === TrackSuggestionKind::Message) {
            $suggestion->update(['status' => TrackSuggestionStatus::NeedsReview]);
            $this->reviewNotifier->notify($suggestion);

            return;
        }

        [$catalogTrack, $score] = $this->findCatalogTrack($suggestion);

        if ($catalogTrack === null) {
            $suggestion->update([
                'status' => TrackSuggestionStatus::NotFound,
                'match_score' => $score,
            ]);
            $this->reviewNotifier->notify($suggestion);

            return;
        }

        $this->evaluate($this->attachMatch($suggestion, $catalogTrack, $score));
    }

    /**
     * Re-runs the duplicate check and the auto-accept rules on an open, matched suggestion.
     */
    public function evaluate(TrackSuggestion $suggestion): void
    {
        $suggestion->loadMissing('room');

        if (! $suggestion->status->isOpen() || ! $suggestion->isMatched()) {
            return;
        }

        if ($this->trackIndex->roomContains($suggestion->room, $suggestion->provider, $suggestion->provider_id, $suggestion->match_key)) {
            $suggestion->update(['status' => TrackSuggestionStatus::AlreadyInPlaylist, 'checks' => null]);
            $this->reviewNotifier->withdraw($suggestion);
            $this->notifyDeclined($suggestion);

            return;
        }

        $blockers = $this->autoAcceptPolicy->blockers($suggestion);

        if ($blockers === []) {
            $this->accept($suggestion, null);

            return;
        }

        $wasPending = $suggestion->status === TrackSuggestionStatus::Pending;
        $suggestion->update(['status' => TrackSuggestionStatus::NeedsReview, 'checks' => $blockers]);

        // Re-evaluations (daily run, new requester) must not ask the moderators again.
        if ($wasPending) {
            $this->reviewNotifier->notify($suggestion);
        }
    }

    /**
     * Asks the playlist moderators to handle a suggestion created directly in the review queue (free-text message).
     */
    public function askModerators(TrackSuggestion $suggestion): void
    {
        $this->reviewNotifier->notify($suggestion);
    }

    /**
     * Adds the suggested track to the playlist. Returns the resulting status (Accepted or AlreadyInPlaylist).
     */
    public function accept(TrackSuggestion $suggestion, ?User $reviewer, ?int $playlistId = null): TrackSuggestionStatus
    {
        return DB::transaction(function () use ($suggestion, $reviewer, $playlistId) {
            $suggestion = TrackSuggestion::query()->with('room')->lockForUpdate()->findOrFail($suggestion->id);

            if (! $suggestion->status->isOpen()) {
                return $suggestion->status;
            }

            if (! $suggestion->isMatched()) {
                throw ValidationException::withMessages(['suggestion' => __('Track suggestion has no matching track')]);
            }

            $playlist = $this->roomPlaylist($suggestion, $playlistId ?? $suggestion->playlist_id);
            $this->trackIndex->forget($playlist->id);

            if ($this->trackIndex->roomContains($suggestion->room, $suggestion->provider, $suggestion->provider_id, $suggestion->match_key)) {
                $suggestion->update($this->reviewAttributes(TrackSuggestionStatus::AlreadyInPlaylist, $reviewer));
                DB::afterCommit(function () use ($suggestion) {
                    $this->reviewNotifier->withdraw($suggestion);
                    $this->notifyDeclined($suggestion);
                });

                return TrackSuggestionStatus::AlreadyInPlaylist;
            }

            $track = $this->playlistTracks->add(
                $playlist,
                [
                    'provider' => $suggestion->provider,
                    'provider_id' => $suggestion->provider_id,
                    'provider_url' => (string) $suggestion->provider_url,
                    'preview_url' => $suggestion->provider.'://'.$suggestion->provider_id,
                    'artwork_url' => (string) $suggestion->artwork_url,
                    'artist_name' => (string) $suggestion->artist_name,
                    'track_name' => (string) $suggestion->track_name,
                ],
                $reviewer,
                $reviewer === null
                    ? 'Le titre '.$suggestion->track_name.' de '.$suggestion->artist_name.' a été ajouté automatiquement, suggéré par '.$suggestion->requests_count.' joueur(s).'
                    : null,
                $suggestion->user_id,
            );

            $suggestion->update([
                ...$this->reviewAttributes(TrackSuggestionStatus::Accepted, $reviewer),
                'playlist_id' => $playlist->id,
                'track_id' => $track->id,
            ]);

            DB::afterCommit(function () use ($suggestion) {
                $this->reviewNotifier->withdraw($suggestion);
                $this->notifyRequesters($suggestion, new TrackSuggestionAccepted($suggestion));
            });

            return TrackSuggestionStatus::Accepted;
        });
    }

    public function reject(TrackSuggestion $suggestion, User $reviewer): void
    {
        $rejected = $this->close($suggestion, TrackSuggestionStatus::Rejected, $reviewer);

        if ($rejected !== null) {
            $this->reviewNotifier->withdraw($rejected);
            $this->notifyDeclined($rejected);
        }
    }

    /**
     * Marks a message (or anything else open) as handled.
     */
    public function archive(TrackSuggestion $suggestion, User $reviewer): void
    {
        $archived = $this->close($suggestion, TrackSuggestionStatus::Archived, $reviewer);

        if ($archived !== null) {
            $this->reviewNotifier->withdraw($archived);
        }
    }

    /**
     * Lets a moderator point a suggestion at another catalogue track. Returns the suggestion that holds the
     * match afterwards (another open suggestion of the room may already ask for that song).
     *
     * @throws ProviderException
     */
    public function rematch(TrackSuggestion $suggestion, string $providerId, ?User $reviewer = null): TrackSuggestion
    {
        $catalogTrack = $this->catalog->find($providerId);

        if ($catalogTrack === null || ! $catalogTrack->playable) {
            throw ValidationException::withMessages(['provider_id' => __('Track suggestion track unavailable')]);
        }

        $suggestion->status = TrackSuggestionStatus::NeedsReview;
        $suggestion->kind = TrackSuggestionKind::Track;

        $holder = $this->attachMatch($suggestion, $catalogTrack, 100);

        if ($this->trackIndex->roomContains($holder->room, $holder->provider, $holder->provider_id, $holder->match_key)) {
            $holder->update($this->reviewAttributes(TrackSuggestionStatus::AlreadyInPlaylist, $reviewer));
            $this->reviewNotifier->withdraw($holder);
            $this->notifyDeclined($holder);
        }

        return $holder;
    }

    /**
     * Playable catalogue tracks a moderator can point a suggestion at.
     *
     * @return list<array<string, mixed>>
     *
     * @throws ProviderException
     */
    public function searchCatalog(string $term): array
    {
        return collect($this->catalog->search($term, 10))
            ->filter(fn (CatalogTrack $track) => $track->playable)
            ->map(fn (CatalogTrack $track) => [
                'provider_id' => $track->providerId,
                'artist_name' => $track->artistName,
                'track_name' => $track->trackName,
                'album_name' => $track->albumName,
                'artwork_url' => $track->artworkUrl,
                'preview_url' => $track->previewUrl,
                'popularity' => $track->popularity,
            ])
            ->values()
            ->all();
    }

    /**
     * Records that another player asked for the same suggestion.
     */
    public function addRequester(TrackSuggestion $suggestion, User $user): void
    {
        DB::table('track_suggestion_requests')->insertOrIgnore([
            'track_suggestion_id' => $suggestion->id,
            'user_id' => $user->id,
            'created_at' => now(),
        ]);

        $this->refreshRequestsCount($suggestion);
    }

    /**
     * Old suggestions imported from notifications stay silent: their authors asked long ago.
     */
    private function notifyDeclined(TrackSuggestion $suggestion): void
    {
        if ($suggestion->kind !== TrackSuggestionKind::Track || $suggestion->source === TrackSuggestionSource::Legacy) {
            return;
        }

        $this->notifyRequesters($suggestion, new TrackSuggestionDeclined($suggestion));
    }

    /**
     * Players who asked for the song learn what happened to it (the reviewer excepted).
     */
    private function notifyRequesters(TrackSuggestion $suggestion, BaseNotification $notification): void
    {
        $requesters = $suggestion->requesters()
            ->when($suggestion->reviewed_by !== null, fn ($query) => $query->whereKeyNot($suggestion->reviewed_by))
            ->get(['users.id']);

        if ($requesters->isEmpty()) {
            return;
        }

        Notification::send($requesters, $notification);

        foreach ($requesters as $requester) {
            Cache::forget($requester->id.'_unread_notifications');
        }
    }

    /**
     * @return array{0: CatalogTrack|null, 1: int|null}
     *
     * @throws ProviderException
     */
    private function findCatalogTrack(TrackSuggestion $suggestion): array
    {
        if ($suggestion->provider_id !== null) {
            $catalogTrack = $this->catalog->find($suggestion->provider_id);

            return [$catalogTrack?->playable ? $catalogTrack : null, $catalogTrack ? 100 : null];
        }

        $best = $this->resolver->resolve((string) $suggestion->query);

        if ($best === null || $best['score'] < config('track_suggestions.review_min_match_score')) {
            return [null, $best['score'] ?? null];
        }

        // Search results lack the release date: the details call also confirms the track is still playable.
        $details = $this->catalog->find($best['track']->providerId);

        return [$details?->playable ? $details : null, $best['score']];
    }

    /**
     * Stores the match on the suggestion, or merges the suggestion into the room's existing one for the same song.
     */
    private function attachMatch(TrackSuggestion $suggestion, CatalogTrack $catalogTrack, int $score, bool $retry = true): TrackSuggestion
    {
        $suggestion->loadMissing('room');
        $suggestion->fill([
            ...$catalogTrack->toArray(),
            'match_score' => $score,
            'match_key' => $this->matcher->matchKey($catalogTrack->artistName, $catalogTrack->trackName),
            'playlist_id' => $suggestion->playlist_id ?? $this->trackIndex->targetPlaylistId($suggestion->room),
        ]);

        try {
            return DB::transaction(function () use ($suggestion) {
                $existing = TrackSuggestion::query()
                    ->where('room_id', $suggestion->room_id)
                    ->where('match_key', $suggestion->match_key)
                    ->whereKeyNot($suggestion->id)
                    ->lockForUpdate()
                    ->first();

                if ($existing === null) {
                    $suggestion->save();

                    return $suggestion;
                }

                $this->mergeInto($suggestion, $existing);

                return $existing->setRelation('room', $suggestion->room);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (! $retry) {
                throw $exception;
            }

            return $this->attachMatch($suggestion, $catalogTrack, $score, false);
        }
    }

    private function mergeInto(TrackSuggestion $duplicate, TrackSuggestion $target): void
    {
        $requesterIds = DB::table('track_suggestion_requests')
            ->where('track_suggestion_id', $duplicate->id)
            ->pluck('user_id');

        if ($duplicate->user_id !== null) {
            $requesterIds->push($duplicate->user_id);
        }

        DB::table('track_suggestion_requests')->insertOrIgnore(
            $requesterIds->unique()->map(fn ($userId) => [
                'track_suggestion_id' => $target->id,
                'user_id' => $userId,
                'created_at' => now(),
            ])->values()->all(),
        );

        if ($duplicate->exists) {
            $duplicate->delete();
            DB::afterCommit(fn () => $this->reviewNotifier->withdraw($duplicate));
        }

        $this->refreshRequestsCount($target);
    }

    private function refreshRequestsCount(TrackSuggestion $suggestion): void
    {
        $count = DB::table('track_suggestion_requests')->where('track_suggestion_id', $suggestion->id)->count();

        $suggestion->update(['requests_count' => max(1, $count)]);
    }

    private function roomPlaylist(TrackSuggestion $suggestion, ?int $playlistId): Playlist
    {
        if ($playlistId === null || ! in_array($playlistId, $this->trackIndex->roomPlaylistIds($suggestion->room), true)) {
            throw ValidationException::withMessages(['playlist_id' => __('Track suggestion playlist required')]);
        }

        return Playlist::query()->findOrFail($playlistId);
    }

    /**
     * @return TrackSuggestion|null The closed suggestion, null when someone else had already handled it
     */
    private function close(TrackSuggestion $suggestion, TrackSuggestionStatus $status, User $reviewer): ?TrackSuggestion
    {
        return DB::transaction(function () use ($suggestion, $status, $reviewer) {
            $suggestion = TrackSuggestion::query()->lockForUpdate()->findOrFail($suggestion->id);

            if (! $suggestion->status->isOpen()) {
                return null;
            }

            $suggestion->update($this->reviewAttributes($status, $reviewer));

            return $suggestion;
        });
    }

    /**
     * @return array{status: TrackSuggestionStatus, reviewed_by: int|null, reviewed_at: Carbon, checks: null}
     */
    private function reviewAttributes(TrackSuggestionStatus $status, ?User $reviewer): array
    {
        return [
            'status' => $status,
            'reviewed_by' => $reviewer?->id,
            'reviewed_at' => now(),
            'checks' => null,
        ];
    }
}
