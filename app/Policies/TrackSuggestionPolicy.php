<?php

namespace App\Policies;

use App\Models\TrackSuggestion;
use App\Models\User;
use App\Services\Moderation\ModerationTrackSuggestionService;

class TrackSuggestionPolicy
{
    public function __construct(private ModerationTrackSuggestionService $moderation) {}

    /**
     * Accept, reject, archive or rematch a suggestion: moderators of its room and administrators.
     */
    public function review(User $user, TrackSuggestion $suggestion): bool
    {
        return $this->moderation->canReview($user, $suggestion);
    }
}
