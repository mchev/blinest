<?php

namespace App\Policies;

use App\Models\Track;
use App\Models\User;
use App\Services\Moderation\ModerationTrackQualityService;

class TrackPolicy
{
    public function __construct(private ModerationTrackQualityService $quality) {}

    /**
     * Keep or delete a flagged track: moderators of a public room playing it and administrators.
     */
    public function manageQuality(User $user, Track $track): bool
    {
        return $this->quality->canManage($user, $track);
    }
}
