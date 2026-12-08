<?php

namespace App\Services\Moderation;

use App\Enums\TrackDownvoteReason;
use App\Jobs\ProcessDeletedTrack;
use App\Models\Room;
use App\Models\Track;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tracks of public rooms that players flag through actionable downvotes, or that almost nobody finds.
 */
class ModerationTrackQualityService
{
    public const FLAG_LOW_FIND_RATE = 'low_find_rate';

    private const COMMENTS_PER_TRACK = 5;

    private const CACHE_SECONDS = 600;

    /**
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(User $user, int $page, int $perPage = 20): LengthAwarePaginator
    {
        $playlistIds = $this->reviewablePlaylistIds($user);
        $flags = $this->flags($playlistIds);
        $pageFlags = array_slice($flags, ($page - 1) * $perPage, $perPage, true);

        $tracks = Track::query()
            ->whereIn('id', array_keys($pageFlags))
            ->with(['answers', 'playlist:id,name'])
            ->get()
            ->keyBy('id');
        $comments = $this->recentComments($tracks);

        $items = collect($pageFlags)
            ->filter(fn (array $trackFlags, int $trackId) => $tracks->has($trackId))
            ->map(fn (array $trackFlags, int $trackId) => $this->present($tracks[$trackId], $trackFlags, $comments[$trackId] ?? []))
            ->values();

        return new LengthAwarePaginator($items, count($flags), $perPage, $page, [
            'path' => request()->url(),
            'query' => request()->query(),
        ]);
    }

    public function canManage(User $user, Track $track): bool
    {
        return $user->isAdministrator() || in_array($track->playlist_id, $this->reviewablePlaylistIds($user), true);
    }

    /**
     * Hides the track until new actionable downvotes arrive.
     */
    public function dismiss(Track $track): void
    {
        $track->forceFill(['quality_reviewed_at' => now()])->save();
        $this->forgetFlags();
    }

    public function delete(Track $track, User $user): void
    {
        ProcessDeletedTrack::dispatch($track, $user);
        $this->forgetFlags();
    }

    /**
     * Flags per track, most flagged first.
     *
     * @param  list<int>  $playlistIds
     * @return array<int, array<string, int|float>> track id => [flag => downvotes count | find rate]
     */
    private function flags(array $playlistIds): array
    {
        if ($playlistIds === []) {
            return [];
        }

        sort($playlistIds);

        return Cache::remember(
            $this->flagsCacheKey().':'.md5(implode(',', $playlistIds)),
            self::CACHE_SECONDS,
            function () use ($playlistIds) {
                $flags = [];

                $this->unreviewedDownvotes($playlistIds)
                    ->whereIn('votes.downvote_reason', array_map(fn (TrackDownvoteReason $reason) => $reason->value, TrackDownvoteReason::actionable()))
                    ->groupBy('votes.votable_id', 'votes.downvote_reason')
                    ->selectRaw('votes.votable_id as track_id, votes.downvote_reason as reason, COUNT(*) as total')
                    ->get()
                    ->filter(fn (object $row) => $row->total >= $this->threshold(TrackDownvoteReason::from($row->reason)))
                    ->each(function (object $row) use (&$flags) {
                        $flags[(int) $row->track_id][$row->reason] = (int) $row->total;
                    });

                DB::table('tracks')
                    ->whereIn('playlist_id', $playlistIds)
                    ->whereNull('quality_reviewed_at')
                    ->where('stat_players', '>=', config('track_suggestions.quality.min_players_for_stats'))
                    ->whereRaw('stat_finds < stat_players * ?', [config('track_suggestions.quality.min_find_rate')])
                    ->select(['id', 'stat_players', 'stat_finds'])
                    ->get()
                    ->each(function (object $track) use (&$flags) {
                        $flags[(int) $track->id][self::FLAG_LOW_FIND_RATE] = round($track->stat_finds / $track->stat_players, 3);
                    });

                uasort($flags, fn (array $left, array $right) => $this->weight($right) <=> $this->weight($left));

                return $flags;
            },
        );
    }

    /**
     * Downvotes cast since the track was last reviewed, on the given playlists.
     *
     * @param  list<int>  $playlistIds
     */
    private function unreviewedDownvotes(array $playlistIds): QueryBuilder
    {
        return DB::table('votes')
            ->join('tracks', 'tracks.id', '=', 'votes.votable_id')
            ->where('votes.votable_type', (new Track)->getMorphClass())
            ->where('votes.votes', '<', 0)
            ->whereIn('tracks.playlist_id', $playlistIds)
            ->where(fn ($query) => $query->whereNull('tracks.quality_reviewed_at')->orWhereColumn('votes.created_at', '>', 'tracks.quality_reviewed_at'));
    }

    /**
     * A precise report (wrong answer, missing answer...) is worth a look on its own; sound or passage complaints need several.
     */
    private function threshold(TrackDownvoteReason $reason): int
    {
        return in_array($reason, TrackDownvoteReason::reportedProblems(), true)
            ? (int) config('track_suggestions.quality.min_report_downvotes')
            : (int) config('track_suggestions.quality.min_reason_downvotes');
    }

    /**
     * Latest comments players left with their downvotes, per track.
     *
     * @param  Collection<int, Track>  $tracks
     * @return array<int, list<array{reason: string, comment: string, created_at: string}>>
     */
    private function recentComments(Collection $tracks): array
    {
        if ($tracks->isEmpty()) {
            return [];
        }

        $comments = [];

        $this->unreviewedDownvotes($tracks->pluck('playlist_id')->unique()->values()->all())
            ->whereIn('votes.votable_id', $tracks->modelKeys())
            ->whereNotNull('votes.downvote_comment')
            ->orderByDesc('votes.id')
            ->limit(self::COMMENTS_PER_TRACK * $tracks->count())
            ->get(['votes.votable_id', 'votes.downvote_reason', 'votes.downvote_comment', 'votes.created_at'])
            ->each(function (object $vote) use (&$comments) {
                $trackId = (int) $vote->votable_id;

                if (count($comments[$trackId] ?? []) < self::COMMENTS_PER_TRACK) {
                    $comments[$trackId][] = [
                        'reason' => (string) $vote->downvote_reason,
                        'comment' => (string) $vote->downvote_comment,
                        'created_at' => (string) $vote->created_at,
                    ];
                }
            });

        return $comments;
    }

    /**
     * @param  array<string, int|float>  $trackFlags
     */
    private function weight(array $trackFlags): int
    {
        return array_sum(array_map(
            fn (string $flag, int|float $value) => $flag === self::FLAG_LOW_FIND_RATE ? 3 : (int) $value,
            array_keys($trackFlags),
            $trackFlags,
        ));
    }

    /**
     * Playlists of the public rooms the user moderates (all public rooms for administrators).
     *
     * @return list<int>
     */
    private function reviewablePlaylistIds(User $user): array
    {
        return DB::table('playlist_room')
            ->whereIn('room_id', Room::query()
                ->isPublic()
                ->when(! $user->isAdministrator(), fn (Builder $query) => $query->whereHas('moderators', fn (Builder $query) => $query->where('users.id', $user->id)))
                ->select('rooms.id'))
            ->distinct()
            ->pluck('playlist_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  array<string, int|float>  $trackFlags
     * @param  list<array{reason: string, comment: string, created_at: string}>  $comments
     * @return array<string, mixed>
     */
    private function present(Track $track, array $trackFlags, array $comments): array
    {
        $answers = $track->answers->keyBy(fn ($answer) => (string) $answer->answer_type_id);

        return [
            'id' => $track->id,
            'artist' => $answers->get('1')?->value,
            'title' => $answers->get('2')?->value,
            'artwork_url' => $track->artwork_url,
            'track_url' => $track->track_url,
            'playlist' => $track->playlist?->only(['id', 'name']),
            'flags' => $trackFlags,
            'comments' => $comments,
            'stat_players' => $track->stat_players,
            'find_rate' => $track->stat_players > 0 ? round($track->stat_finds / $track->stat_players, 3) : null,
            'dificulty' => $track->dificulty,
        ];
    }

    private function forgetFlags(): void
    {
        Cache::increment('moderation_track_quality_version');
    }

    private function flagsCacheKey(): string
    {
        return 'moderation_track_quality:v'.(int) Cache::get('moderation_track_quality_version', 0);
    }
}
