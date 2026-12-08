<?php

namespace App\Services\Playlists;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionStatus;
use App\Models\Playlist;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists the player suggestions sent for a playlist, so its editors can follow what the automatic processing did.
 */
class PlaylistSuggestionsService
{
    public const string FILTER_ALL = 'all';

    public const string FILTER_WAITING = 'waiting';

    public const string FILTER_NOT_FOUND = 'not_found';

    public const string FILTER_ADDED = 'added';

    public const string FILTER_ALREADY = 'already';

    public const string FILTER_CLOSED = 'closed';

    private const int PER_PAGE = 10;

    /**
     * @return array{
     *     filter: string,
     *     counts: array<string, int>,
     *     items: list<array<string, mixed>>,
     *     page: int,
     *     last_page: int,
     *     total: int,
     * }
     */
    public function forPlaylist(Playlist $playlist, User $user, ?string $filter, int $page = 1): array
    {
        $filter = in_array($filter, self::filters(), true) ? $filter : self::FILTER_ALL;
        $rooms = $playlist->rooms()->get(['rooms.id', 'rooms.name', 'rooms.slug', 'rooms.is_public']);
        $reviewableRoomIds = $this->reviewableRoomIds($user, $rooms);

        $suggestions = $this->filtered($this->scope($playlist, $rooms->modelKeys()), $filter)
            ->with(['room:id,name,slug', 'user:id,name', 'reviewer:id,name'])
            ->latest('updated_at')
            ->latest('id')
            ->paginate(self::PER_PAGE, ['*'], 'suggestions_page', max($page, 1));

        return [
            'filter' => $filter,
            'counts' => $this->counts($playlist, $rooms->modelKeys()),
            'items' => $suggestions->getCollection()
                ->map(fn (TrackSuggestion $suggestion) => $this->present($suggestion, in_array($suggestion->room_id, $reviewableRoomIds, true)))
                ->values()
                ->all(),
            'page' => $suggestions->currentPage(),
            'last_page' => $suggestions->lastPage(),
            'total' => $suggestions->total(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function filters(): array
    {
        return [self::FILTER_ALL, self::FILTER_WAITING, self::FILTER_NOT_FOUND, self::FILTER_ADDED, self::FILTER_ALREADY, self::FILTER_CLOSED];
    }

    /**
     * Suggestions aimed at this playlist, plus the ones of its rooms still waiting for a playlist to be chosen.
     *
     * @param  list<int>  $roomIds
     * @return Builder<TrackSuggestion>
     */
    private function scope(Playlist $playlist, array $roomIds): Builder
    {
        return TrackSuggestion::query()->where(fn (Builder $query) => $query
            ->where('playlist_id', $playlist->id)
            ->orWhere(fn (Builder $query) => $query->whereNull('playlist_id')->whereIn('room_id', $roomIds)));
    }

    /**
     * @param  Builder<TrackSuggestion>  $query
     * @return Builder<TrackSuggestion>
     */
    private function filtered(Builder $query, string $filter): Builder
    {
        $statuses = $this->filterStatuses($filter);

        return $statuses === null ? $query : $query->whereIn('status', $statuses);
    }

    /**
     * @return list<TrackSuggestionStatus>|null
     */
    private function filterStatuses(string $filter): ?array
    {
        return match ($filter) {
            self::FILTER_WAITING => [TrackSuggestionStatus::Pending, TrackSuggestionStatus::NeedsReview],
            self::FILTER_NOT_FOUND => [TrackSuggestionStatus::NotFound],
            self::FILTER_ADDED => [TrackSuggestionStatus::Accepted],
            self::FILTER_ALREADY => [TrackSuggestionStatus::AlreadyInPlaylist],
            self::FILTER_CLOSED => [TrackSuggestionStatus::Rejected, TrackSuggestionStatus::Archived],
            default => null,
        };
    }

    /**
     * @param  list<int>  $roomIds
     * @return array<string, int>
     */
    private function counts(Playlist $playlist, array $roomIds): array
    {
        $totals = $this->scope($playlist, $roomIds)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->toBase()
            ->pluck('total', 'status');

        return collect(self::filters())
            ->mapWithKeys(fn (string $filter) => [$filter => (int) collect($this->filterStatuses($filter) ?? TrackSuggestionStatus::cases())
                ->sum(fn (TrackSuggestionStatus $status) => $totals[$status->value] ?? 0)])
            ->all();
    }

    /**
     * Public rooms of this playlist whose suggestions the user can handle in the moderation queue.
     *
     * @param  Collection<int, Room>  $rooms
     * @return list<int>
     */
    private function reviewableRoomIds(User $user, Collection $rooms): array
    {
        $publicRoomIds = $rooms->filter(fn (Room $room) => (bool) $room->is_public)->modelKeys();

        if ($user->isAdministrator()) {
            return $publicRoomIds;
        }

        return $user->moderatedRooms()->whereIn('rooms.id', $publicRoomIds)->pluck('rooms.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function present(TrackSuggestion $suggestion, bool $reviewable): array
    {
        return [
            'id' => $suggestion->id,
            'kind' => $suggestion->kind->value,
            'status' => $suggestion->status->value,
            'body' => $suggestion->body,
            'query' => $suggestion->query,
            'artist_name' => $suggestion->artist_name,
            'track_name' => $suggestion->track_name,
            'artwork_url' => $suggestion->artwork_url,
            'match_score' => $suggestion->match_score,
            'requests_count' => $suggestion->requests_count,
            'checks' => $suggestion->checks ?? [],
            'automatic' => $suggestion->reviewed_by === null,
            'track_id' => $suggestion->track_id,
            'room' => $suggestion->room?->only(['id', 'name', 'slug']),
            'user' => $suggestion->user?->only(['id', 'name']),
            'reviewer' => $suggestion->reviewer?->only(['id', 'name']),
            'created_at' => $suggestion->created_at?->toIso8601String(),
            'updated_at' => $suggestion->updated_at?->toIso8601String(),
            'moderation_url' => $reviewable && $suggestion->status->isOpen() && $suggestion->status !== TrackSuggestionStatus::Pending
                ? route('moderation.suggestions.index', [
                    'tab' => match (true) {
                        $suggestion->kind === TrackSuggestionKind::Message => 'messages',
                        $suggestion->status === TrackSuggestionStatus::NotFound => 'not_found',
                        default => 'review',
                    },
                    'room_id' => $suggestion->room_id,
                    'search' => $suggestion->track_name ?? $suggestion->query,
                ])
                : null,
        ];
    }
}
