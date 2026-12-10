<?php

namespace App\Policies;

use App\Models\Track;
use App\Models\User;
use App\Services\Moderation\ModerationTrackQualityService;

class TrackPolicy
{
    public function __construct(private ModerationTrackQualityService $quality) {}

    /**
     * Edit a track and its answers: the playlist owner, its moderators and administrators.
     */
    public function update(User $user, Track $track): bool
    {
        return $track->playlist !== null && $user->canEditPlaylist($track->playlist);
    }

    /**
     * Keep or delete a flagged track: moderators of a public room playing it and administrators.
     */
    public function manageQuality(User $user, Track $track): bool
    {
        return $this->quality->canManage($user, $track);
    }
}
