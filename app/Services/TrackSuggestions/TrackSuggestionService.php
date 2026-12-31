<?php

namespace App\Services\TrackSuggestions;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionRejectionReason;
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
use Illuminate\Support\Collection;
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

    public function reject(TrackSuggestion $suggestion, User $reviewer, TrackSuggestionRejectionReason $reason): void
    {
        $rejected = $this->close($suggestion, TrackSuggestionStatus::Rejected, $reviewer, $reason);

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

        // Already handled for other players: merging the suggestion has given its authors the answer.
        if (! $holder->status->isOpen()) {
            return $holder;
        }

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
     * A player asks for a song the room already received: their request may get it added, goes back to the
     * moderators when the song has left the room since, or they learn at once what was decided.
     */
    public function requestAgain(TrackSuggestion $suggestion, User $user): void
    {
        $suggestion = DB::transaction(function () use ($suggestion, $user) {
            $suggestion = TrackSuggestion::query()->with('room')->lockForUpdate()->findOrFail($suggestion->id);
            $this->addRequesters($suggestion, collect([$user->id]));

            if ($this->hasLeftTheRoom($suggestion)) {
                $this->reopen($suggestion, $user->id);
            }

            return $suggestion;
        });

        if ($suggestion->status->isOpen()) {
            $this->evaluate($suggestion);

            return;
        }

        $this->answerLateRequesters($suggestion, collect([$user->id]));
    }

    /**
     * Records who asked for the suggestion. Asking again renews the date of the request.
     *
     * @param  Collection<int, int>  $userIds
     */
    private function addRequesters(TrackSuggestion $suggestion, Collection $userIds): void
    {
        DB::table('track_suggestion_requests')->upsert(
            $userIds->map(fn ($userId) => [
                'track_suggestion_id' => $suggestion->id,
                'user_id' => $userId,
                'created_at' => now(),
            ])->all(),
            ['track_suggestion_id', 'user_id'],
            ['created_at'],
        );

        $this->refreshRequestsCount($suggestion);
    }

    /**
     * Whether the song was in the room when the suggestion was closed, and no longer is.
     */
    private function hasLeftTheRoom(TrackSuggestion $suggestion): bool
    {
        return in_array($suggestion->status, [TrackSuggestionStatus::Accepted, TrackSuggestionStatus::AlreadyInPlaylist], true)
            && ! $this->trackIndex->roomContains($suggestion->room, $suggestion->provider, $suggestion->provider_id, $suggestion->match_key);
    }

    /**
     * Puts a closed suggestion back in the moderators' queue, on behalf of the player who asks for it now.
     */
    private function reopen(TrackSuggestion $suggestion, ?int $userId): void
    {
        $isPlaylistInRoom = in_array($suggestion->playlist_id, $this->trackIndex->roomPlaylistIds($suggestion->room), true);

        $suggestion->fill([
            'status' => TrackSuggestionStatus::NeedsReview,
            'source' => TrackSuggestionSource::User,
            'user_id' => $userId,
            'playlist_id' => $isPlaylistInRoom ? $suggestion->playlist_id : $this->trackIndex->targetPlaylistId($suggestion->room),
            'track_id' => null,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'reopened_at' => now(),
        ]);
        $suggestion->checks = $this->autoAcceptPolicy->blockers($suggestion);
        $suggestion->save();
        $suggestion->unsetRelation('user');

        DB::afterCommit(fn () => $this->reviewNotifier->notify($suggestion));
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
     * Players who asked for the song learn what happened to it (the reviewer excepted). Once a suggestion was
     * reopened, those answered the first time are left alone unless they asked again.
     */
    private function notifyRequesters(TrackSuggestion $suggestion, BaseNotification $notification): void
    {
        $this->notifyPlayers(
            $suggestion->requesters()
                ->when($suggestion->reviewed_by !== null, fn ($query) => $query->whereKeyNot($suggestion->reviewed_by))
                ->when($suggestion->reopened_at !== null, fn ($query) => $query->where('track_suggestion_requests.created_at', '>=', $suggestion->reopened_at))
                ->get(['users.id']),
            $notification,
        );
    }

    /**
     * Gives the players who ask for a song after the decision the answer the first ones received.
     *
     * @param  Collection<int, int>  $userIds
     */
    private function answerLateRequesters(TrackSuggestion $suggestion, Collection $userIds): void
    {
        $outcome = match (true) {
            $this->trackIndex->roomContains($suggestion->room, $suggestion->provider, $suggestion->provider_id, $suggestion->match_key) => TrackSuggestionStatus::AlreadyInPlaylist,
            $suggestion->status === TrackSuggestionStatus::Rejected => TrackSuggestionStatus::Rejected,
            default => null,
        };

        if ($outcome === null) {
            return;
        }

        $this->notifyPlayers(
            User::query()->whereKey($userIds->all())->get(['id']),
            new TrackSuggestionDeclined($suggestion, $outcome),
        );
    }

    /**
     * @param  Collection<int, User>  $requesters
     */
    private function notifyPlayers(Collection $requesters, BaseNotification $notification): void
    {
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

        $requesterIds = $requesterIds->unique()->values();

        if ($duplicate->exists) {
            $duplicate->delete();
            DB::afterCommit(fn () => $this->reviewNotifier->withdraw($duplicate));
        }

        $this->addRequesters($target, $requesterIds);

        if ($target->status->isOpen() || $duplicate->source === TrackSuggestionSource::Legacy) {
            return;
        }

        if ($this->hasLeftTheRoom($target)) {
            $this->reopen($target, $duplicate->user_id);
        } else {
            DB::afterCommit(fn () => $this->answerLateRequesters($target, $requesterIds));
        }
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
    private function close(TrackSuggestion $suggestion, TrackSuggestionStatus $status, User $reviewer, ?TrackSuggestionRejectionReason $reason = null): ?TrackSuggestion
    {
        return DB::transaction(function () use ($suggestion, $status, $reviewer, $reason) {
            $suggestion = TrackSuggestion::query()->lockForUpdate()->findOrFail($suggestion->id);

            if (! $suggestion->status->isOpen()) {
                return null;
            }

            $suggestion->update([...$this->reviewAttributes($status, $reviewer), 'rejection_reason' => $reason]);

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
