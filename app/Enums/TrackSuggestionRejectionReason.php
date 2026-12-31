<?php

namespace App\Enums;

/**
 * Why a moderator did not add a suggested song. Players receive a message written for each reason.
 */
enum TrackSuggestionRejectionReason: string
{
    case AlreadyPresent = 'already_present';
    case NotWellKnown = 'not_well_known';
    case ArtistWellRepresented = 'artist_well_represented';
    case OffTheme = 'off_theme';
    case UnsuitableExcerpt = 'unsuitable_excerpt';
    case Unavailable = 'unavailable';
    case Other = 'other';
}
