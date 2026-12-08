<?php

namespace App\Services\Playlists;

use App\Enums\TrackSuggestionStatus;
use App\Models\Playlist;
use App\Models\TrackSuggestion;
use App\Models\User;
use App\Services\Moderation\ModerationTrackSuggestionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * The suggestion queue of a playlist: its editors handle the players' requests where they manage the tracks.
 */
class PlaylistSuggestionsService
{
    private const int PER_PAGE = 10;

    private const int PENDING_COUNT_TTL_SECONDS = 60;

    public function __construct(private ModerationTrackSuggestionService $moderation) {}

    public function canManage(User $user, Playlist $playlist): bool
    {
        return $user->id === $playlist->user_id
            || $user->isPlaylistModerator($playlist)
            || $user->isAdministrator();
    }

    public function concerns(Playlist $playlist, TrackSuggestion $suggestion): bool
    {
        return $this->scope($playlist)->whereKey($suggestion->id)->exists();
    }

    /**
     * @return array{tab: string, counts: array<string, int>, items: list<array<string, mixed>>, page: int, last_page: int}
     */
    public function forPlaylist(Playlist $playlist, ?string $tab, int $page = 1): array
    {
        $counts = collect(ModerationTrackSuggestionService::TABS)
            ->mapWithKeys(fn (string $name) => [$name => $this->tabQuery($playlist, $name)->count()])
            ->all();

        if (! in_array($tab, ModerationTrackSuggestionService::TABS, true)) {
            $tab = collect($counts)
                ->except(ModerationTrackSuggestionService::TAB_HISTORY)
                ->filter()
                ->keys()
                ->first() ?? ModerationTrackSuggestionService::TAB_REVIEW;
        }

        $lastPage = max(1, (int) ceil($counts[$tab] / self::PER_PAGE));
        $page = min(max($page, 1), $lastPage);

        return [
            'tab' => $tab,
            'counts' => $counts,
            'items' => $this->tabQuery($playlist, $tab)
                ->with(['room:id,name,slug', 'user:id,name', 'reviewer:id,name'])
                ->forPage($page, self::PER_PAGE)
                ->get()
                ->map(fn (TrackSuggestion $suggestion) => $this->moderation->present($suggestion))
                ->all(),
            'page' => $page,
            'last_page' => $lastPage,
        ];
    }

    /**
     * Number of suggestions waiting for an editor on each of the given playlists.
     *
     * @param  iterable<Playlist>  $playlists
     * @return array<int, int>
     */
    public function actionableCounts(iterable $playlists): array
    {
        return collect($playlists)
            ->mapWithKeys(fn (Playlist $playlist) => [$playlist->id => $this->actionable($this->scope($playlist))->count()])
            ->all();
    }

    /**
     * Suggestions waiting for the user across the playlists they moderate, each one counted once.
     */
    public function actionableCountFor(User $user): int
    {
        return Cache::remember($this->pendingCountKey($user), self::PENDING_COUNT_TTL_SECONDS, function () use ($user) {
            $playlistIds = $user->moderatedPlaylists()->pluck('playlists.id')->all();

            if ($playlistIds === []) {
                return 0;
            }

            return $this->actionable(TrackSuggestion::query())
                ->where(fn (Builder $query) => $query
                    ->whereIn('playlist_id', $playlistIds)
                    ->orWhere(fn (Builder $query) => $query
                        ->whereNull('playlist_id')
                        ->whereIn('room_id', DB::table('playlist_room')->whereIn('playlist_id', $playlistIds)->select('room_id'))))
                ->count();
        });
    }

    public function forgetActionableCount(User $user): void
    {
        Cache::forget($this->pendingCountKey($user));
    }

    private function pendingCountKey(User $user): string
    {
        return $user->id.'_pending_suggestions';
    }

    /**
     * @param  Builder<TrackSuggestion>  $query
     * @return Builder<TrackSuggestion>
     */
    private function actionable(Builder $query): Builder
    {
        return $query->whereIn('status', [TrackSuggestionStatus::NeedsReview, TrackSuggestionStatus::NotFound]);
    }

    /**
     * The moderation tabs, restricted to the playlist. Suggestions still being matched show up with the ones to review.
     *
     * @return Builder<TrackSuggestion>
     */
    private function tabQuery(Playlist $playlist, string $tab): Builder
    {
        if ($tab !== ModerationTrackSuggestionService::TAB_REVIEW) {
            return $this->moderation->applyTab($this->scope($playlist), $tab);
        }

        return $this->scope($playlist)
            ->whereIn('status', [TrackSuggestionStatus::Pending, TrackSuggestionStatus::NeedsReview])
            ->where(fn (Builder $query) => $query->where('kind', 'track')->orWhere('status', TrackSuggestionStatus::Pending))
            ->orderByDesc('requests_count')
            ->orderByDesc('popularity')
            ->orderBy('id');
    }

    /**
     * Suggestions aimed at this playlist, plus the ones of its rooms still waiting for a playlist to be chosen.
     *
     * @return Builder<TrackSuggestion>
     */
    private function scope(Playlist $playlist): Builder
    {
        return TrackSuggestion::query()->where(fn (Builder $query) => $query
            ->where('playlist_id', $playlist->id)
            ->orWhere(fn (Builder $query) => $query
                ->whereNull('playlist_id')
                ->whereIn('room_id', $playlist->rooms()->select('rooms.id'))));
    }
}
