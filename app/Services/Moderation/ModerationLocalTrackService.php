<?php

namespace App\Services\Moderation;

use App\Jobs\ProcessDeletedTrack;
use App\Models\LocalTrack;
use App\Models\Track;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ModerationLocalTrackService
{
    public const PER_PAGE_OPTIONS = [10, 20, 50];

    private const SORTS = [
        'created_at' => 'local_tracks.created_at',
        'track_name' => 'local_tracks.track_name',
        'artist_name' => 'local_tracks.artist_name',
        'playlists_usage_count' => 'playlists_usage_count',
    ];

    /**
     * How many playlist tracks use each local track, read through the tracks (provider, provider_id) index:
     * only for the page shown, unless the list is sorted by it. A count per row read the whole tracks table
     * once per local track.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginateTracks(
        ?string $search,
        string $sortBy = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 20,
    ): LengthAwarePaginator {
        $sortDirection = $sortDirection === 'asc' ? 'asc' : 'desc';
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $sortsByUsage = $sortBy === 'playlists_usage_count';

        $query = LocalTrack::query()
            ->when(filled($search), fn (Builder $query) => $this->applySearch($query, $search));
        $total = (clone $query)->count();

        $page = $query
            ->with(['user:id,name,photo_path'])
            ->select('local_tracks.*')
            ->when($sortsByUsage, fn (Builder $query) => $query
                ->leftJoinSub($this->usageCounts(), 'track_usage', 'track_usage.local_track_id', '=', 'local_tracks.id')
                ->selectRaw('coalesce(track_usage.uses, 0) as playlists_usage_count'))
            ->orderBy(self::SORTS[$sortBy] ?? self::SORTS['created_at'], $sortDirection)
            ->orderBy('local_tracks.id', $sortDirection)
            ->paginate($perPage, total: $total)
            ->withQueryString();

        if (! $sortsByUsage) {
            $this->loadUsageCounts($page->getCollection());
        }

        return $page->through(fn (LocalTrack $track) => $this->formatTrack($track));
    }

    /**
     * Usage count of every local track that has one.
     */
    private function usageCounts(): QueryBuilder
    {
        return DB::table('tracks')
            ->where('provider', 'local')
            ->selectRaw('CAST(provider_id AS SIGNED INTEGER) as local_track_id, count(*) as uses')
            ->groupBy('provider_id');
    }

    /**
     * @param  Collection<int, LocalTrack>  $tracks
     */
    private function loadUsageCounts(Collection $tracks): void
    {
        if ($tracks->isEmpty()) {
            return;
        }

        $counts = DB::table('tracks')
            ->where('provider', 'local')
            ->whereIn('provider_id', $tracks->map(fn (LocalTrack $track) => (string) $track->id)->all())
            ->groupBy('provider_id')
            ->selectRaw('provider_id, count(*) as uses')
            ->pluck('uses', 'provider_id');

        $tracks->each(fn (LocalTrack $track) => $track->setAttribute('playlists_usage_count', (int) ($counts[(string) $track->id] ?? 0)));
    }

    /**
     * @return array<string, mixed>
     */
    public function formatTrack(LocalTrack $track): array
    {
        return [
            'id' => $track->id,
            'track_name' => $track->track_name,
            'artist_name' => $track->artist_name,
            'audio_url' => $track->audio_url,
            'artwork_url' => $track->artwork_url,
            'created_at' => $track->created_at?->toIso8601String(),
            'playlists_usage_count' => (int) ($track->playlists_usage_count ?? 0),
            'uploader' => $track->user ? [
                'id' => $track->user->id,
                'name' => $track->user->name,
                'photo' => $track->user->photo,
                'profile_url' => route('moderation.users.show', $track->user),
            ] : null,
        ];
    }

    public function deleteTrack(LocalTrack $localTrack, User $actor): void
    {
        if ($localTrack->audio_path) {
            Storage::delete($localTrack->audio_path);
        }

        if ($localTrack->artwork_path) {
            Storage::delete($localTrack->artwork_path);
        }

        $tracks = Track::query()
            ->where('provider', 'local')
            ->where('provider_id', (string) $localTrack->id)
            ->get();

        foreach ($tracks as $track) {
            ProcessDeletedTrack::dispatch($track, $actor);
        }

        $localTrack->delete();
    }

    private function applySearch(Builder $query, string $search): void
    {
        $term = trim($search);

        $query->where(function (Builder $query) use ($term) {
            $query->where('local_tracks.track_name', 'like', '%'.$term.'%')
                ->orWhere('local_tracks.artist_name', 'like', '%'.$term.'%');

            if (ctype_digit($term)) {
                $query->orWhere('local_tracks.id', (int) $term)
                    ->orWhere('local_tracks.user_id', (int) $term);
            }
        });
    }
}
