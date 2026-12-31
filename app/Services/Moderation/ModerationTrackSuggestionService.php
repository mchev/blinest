<?php

namespace App\Services\Moderation;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionStatus;
use App\Models\Room;
use App\Models\TrackSuggestion;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ModerationTrackSuggestionService
{
    public const TAB_REVIEW = 'review';

    public const TAB_NOT_FOUND = 'not_found';

    public const TAB_MESSAGES = 'messages';

    public const TAB_HISTORY = 'history';

    public const TABS = [self::TAB_REVIEW, self::TAB_NOT_FOUND, self::TAB_MESSAGES, self::TAB_HISTORY];

    /**
     * @return array{suggestions: LengthAwarePaginator<int, array<string, mixed>>, counts: array<string, int>, rooms: list<array{id: int, name: string, playlists: list<array{id: int, name: string}>}>}
     */
    public function paginate(User $user, string $tab, ?int $roomId, ?string $search, int $perPage = 20): array
    {
        $rooms = $this->reviewableRooms($user);
        $roomIds = $roomId !== null && $rooms->contains('id', $roomId)
            ? [$roomId]
            : $rooms->pluck('id')->all();

        $suggestions = $this->applyTab(TrackSuggestion::query()->whereIn('room_id', $roomIds), $tab)
            ->when(filled($search), fn (Builder $query) => $query->where(function (Builder $query) use ($search) {
                $query->where('artist_name', 'like', '%'.$search.'%')
                    ->orWhere('track_name', 'like', '%'.$search.'%')
                    ->orWhere('query', 'like', '%'.$search.'%')
                    ->orWhere('body', 'like', '%'.$search.'%');
            }))
            ->with(['room:id,name,slug', 'user:id,name', 'reviewer:id,name'])
            ->paginate(min(max($perPage, 5), 50))
            ->withQueryString()
            ->through(fn (TrackSuggestion $suggestion) => $this->present($suggestion));

        return [
            'suggestions' => $suggestions,
            'counts' => $this->openCounts($roomIds),
            'rooms' => $rooms->map(fn (Room $room) => [
                'id' => $room->id,
                'name' => $room->name,
                'playlists' => $room->playlists->map(fn ($playlist) => ['id' => $playlist->id, 'name' => $playlist->name])->values()->all(),
            ])->values()->all(),
        ];
    }

    public function canReview(User $user, TrackSuggestion $suggestion): bool
    {
        return $user->isAdministrator() || $user->isRoomModerator($suggestion->room);
    }

    /**
     * Public rooms the user may review: all of them for administrators, the ones they moderate otherwise.
     *
     * @return Collection<int, Room>
     */
    private function reviewableRooms(User $user): Collection
    {
        return Room::query()
            ->isPublic()
            ->when(! $user->isAdministrator(), fn (Builder $query) => $query->whereHas('moderators', fn (Builder $query) => $query->where('users.id', $user->id)))
            ->with('playlists:id,name')
            ->orderBy('name')
            ->get(['rooms.id', 'rooms.name']);
    }

    /**
     * @param  Builder<TrackSuggestion>  $query
     * @return Builder<TrackSuggestion>
     */
    public function applyTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            self::TAB_NOT_FOUND => $query->where('status', TrackSuggestionStatus::NotFound)
                ->where('kind', TrackSuggestionKind::Track)
                ->latest('id'),
            self::TAB_MESSAGES => $query->where('status', TrackSuggestionStatus::NeedsReview)
                ->where('kind', TrackSuggestionKind::Message)
                ->latest('id'),
            self::TAB_HISTORY => $query->whereNotIn('status', TrackSuggestionStatus::open())
                ->latest('updated_at'),
            default => $query->where('status', TrackSuggestionStatus::NeedsReview)
                ->where('kind', TrackSuggestionKind::Track)
                ->orderByDesc('requests_count')
                ->orderByDesc('popularity')
                ->orderBy('id'),
        };
    }

    /**
     * @param  list<int>  $roomIds
     * @return array<string, int>
     */
    private function openCounts(array $roomIds): array
    {
        $rows = TrackSuggestion::query()
            ->whereIn('status', [TrackSuggestionStatus::NeedsReview, TrackSuggestionStatus::NotFound])
            ->whereIn('room_id', $roomIds)
            ->selectRaw('status, kind, COUNT(*) as total')
            ->groupBy('status', 'kind')
            ->toBase()
            ->get();

        $count = fn (TrackSuggestionStatus $status, TrackSuggestionKind $kind) => (int) ($rows
            ->first(fn ($row) => $row->status === $status->value && $row->kind === $kind->value)
            ?->total ?? 0);

        return [
            self::TAB_REVIEW => $count(TrackSuggestionStatus::NeedsReview, TrackSuggestionKind::Track),
            self::TAB_NOT_FOUND => $count(TrackSuggestionStatus::NotFound, TrackSuggestionKind::Track),
            self::TAB_MESSAGES => $count(TrackSuggestionStatus::NeedsReview, TrackSuggestionKind::Message),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function present(TrackSuggestion $suggestion): array
    {
        return [
            'id' => $suggestion->id,
            'kind' => $suggestion->kind->value,
            'status' => $suggestion->status->value,
            'rejection_reason' => $suggestion->rejection_reason?->value,
            'source' => $suggestion->source->value,
            'body' => $suggestion->body,
            'query' => $suggestion->query,
            'provider_id' => $suggestion->provider_id,
            'provider_url' => $suggestion->provider_url,
            'artist_name' => $suggestion->artist_name,
            'track_name' => $suggestion->track_name,
            'album_name' => $suggestion->album_name,
            'artwork_url' => $suggestion->artwork_url,
            'popularity' => $suggestion->popularity,
            'release_year' => $suggestion->release_year,
            'match_score' => $suggestion->match_score,
            'requests_count' => $suggestion->requests_count,
            'checks' => $suggestion->checks ?? [],
            'playlist_id' => $suggestion->playlist_id,
            'room' => $suggestion->room?->only(['id', 'name', 'slug']),
            'user' => $suggestion->user?->only(['id', 'name']),
            'reviewer' => $suggestion->reviewer?->only(['id', 'name']),
            'created_at' => $suggestion->created_at?->format('d/m/Y H:i'),
            'reviewed_at' => $suggestion->reviewed_at?->format('d/m/Y H:i'),
        ];
    }
}
