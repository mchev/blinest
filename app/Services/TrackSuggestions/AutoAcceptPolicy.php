<?php

namespace App\Services\TrackSuggestions;

use App\Enums\TrackSuggestionKind;
use App\Enums\TrackSuggestionStatus;
use App\Models\PlaylistTrackRemoval;
use App\Models\TrackSuggestion;
use App\Models\UserLevel;

/**
 * Decides whether a matched suggestion can be added without a moderator, and why not otherwise.
 */
class AutoAcceptPolicy
{
    public const DISABLED = 'disabled';

    public const ROOM_NOT_ELIGIBLE = 'room_not_eligible';

    public const NO_TARGET_PLAYLIST = 'no_target_playlist';

    public const CUSTOM_ANSWERS_PLAYLIST = 'custom_answers_playlist';

    public const LOW_MATCH_SCORE = 'low_match_score';

    public const LOW_POPULARITY = 'low_popularity';

    public const NOT_ENOUGH_REQUESTS = 'not_enough_requests';

    public const ERA_MISMATCH = 'era_mismatch';

    public const DAILY_LIMIT = 'daily_limit';

    /** A moderator already removed this track from the playlist. */
    public const PREVIOUSLY_REMOVED = 'previously_removed';

    /** The song was in the room, left it, and a player asks for it again. */
    public const REMOVED_SINCE = 'removed_since';

    public function __construct(private PlaylistTrackIndex $trackIndex) {}

    /**
     * @return list<string> Reasons preventing auto-acceptance; empty when the suggestion can be accepted.
     */
    public function blockers(TrackSuggestion $suggestion): array
    {
        return [
            ...($suggestion->reopened_at !== null ? [self::REMOVED_SINCE] : []),
            ...$this->ruleBlockers($suggestion),
        ];
    }

    /**
     * @return list<string>
     */
    private function ruleBlockers(TrackSuggestion $suggestion): array
    {
        $config = config('track_suggestions.auto_accept');
        $room = $suggestion->room;

        if (! $config['enabled']) {
            return [self::DISABLED];
        }

        if (! $room->is_public || filled($room->password) || ! in_array($room->slug, $config['room_slugs'], true)) {
            return [self::ROOM_NOT_ELIGIBLE];
        }

        if ($suggestion->playlist_id === null) {
            return [self::NO_TARGET_PLAYLIST];
        }

        $blockers = [];

        if (! $this->trackIndex->usesArtistTitleAnswers($suggestion->playlist_id)) {
            $blockers[] = self::CUSTOM_ANSWERS_PLAYLIST;
        }

        if (($suggestion->match_score ?? 0) < $config['min_match_score']) {
            $blockers[] = self::LOW_MATCH_SCORE;
        }

        if (($suggestion->popularity ?? 0) < $config['min_popularity']) {
            $blockers[] = self::LOW_POPULARITY;
        }

        if (! $this->hasEnoughRequests($suggestion, $config['min_requesters'], $config['trusted_min_level'])) {
            $blockers[] = self::NOT_ENOUGH_REQUESTS;
        }

        if (! $this->matchesRoomEra($suggestion)) {
            $blockers[] = self::ERA_MISMATCH;
        }

        if ($this->wasRemoved($suggestion)) {
            $blockers[] = self::PREVIOUSLY_REMOVED;
        }

        if ($blockers === [] && $this->dailyLimitReached($suggestion, $config['daily_limit_per_playlist'])) {
            $blockers[] = self::DAILY_LIMIT;
        }

        return $blockers;
    }

    /**
     * Decade of rooms such as "annees-80" or "annees-2010".
     */
    public function roomDecade(string $slug): ?int
    {
        if (! preg_match('/^annees-(\d{2}|\d{4})$/', $slug, $match)) {
            return null;
        }

        $decade = (int) $match[1];

        return $decade < 100 ? 1900 + $decade : $decade;
    }

    private function wasRemoved(TrackSuggestion $suggestion): bool
    {
        return $suggestion->provider_id !== null && PlaylistTrackRemoval::query()
            ->where('playlist_id', $suggestion->playlist_id)
            ->where('provider', $suggestion->provider)
            ->where('provider_id', $suggestion->provider_id)
            ->exists();
    }

    private function hasEnoughRequests(TrackSuggestion $suggestion, int $minRequesters, int $trustedMinLevel): bool
    {
        if ($suggestion->requests_count >= $minRequesters) {
            return true;
        }

        $requesterIds = $suggestion->requesters()->pluck('users.id');

        return $requesterIds->isNotEmpty()
            && UserLevel::query()->whereIn('user_id', $requesterIds)->where('level', '>=', $trustedMinLevel)->exists();
    }

    /**
     * The release year must fall in the room's decade. Unknown years are left to a moderator.
     */
    private function matchesRoomEra(TrackSuggestion $suggestion): bool
    {
        $decade = $this->roomDecade((string) $suggestion->room->slug);

        if ($decade === null) {
            return true;
        }

        return $suggestion->release_year !== null
            && $suggestion->release_year >= $decade
            && $suggestion->release_year <= $decade + 9;
    }

    private function dailyLimitReached(TrackSuggestion $suggestion, int $limit): bool
    {
        return TrackSuggestion::query()
            ->where('status', TrackSuggestionStatus::Accepted)
            ->where('kind', TrackSuggestionKind::Track)
            ->where('room_id', $suggestion->room_id)
            ->where('playlist_id', $suggestion->playlist_id)
            ->whereNull('reviewed_by')
            ->where('reviewed_at', '>=', now()->startOfDay())
            ->count() >= $limit;
    }
}
