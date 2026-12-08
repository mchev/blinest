<?php

namespace App\Enums;

enum TrackSuggestionStatus: string
{
    case Pending = 'pending';
    case NeedsReview = 'needs_review';
    case NotFound = 'not_found';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case AlreadyInPlaylist = 'already_in_playlist';
    case Archived = 'archived';

    /**
     * Statuses a moderator still has to act on.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Pending, self::NeedsReview, self::NotFound];
    }

    public function isOpen(): bool
    {
        return in_array($this, self::open(), true);
    }
}
