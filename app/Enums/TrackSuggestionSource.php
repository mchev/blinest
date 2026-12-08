<?php

namespace App\Enums;

enum TrackSuggestionSource: string
{
    case User = 'user';
    case Legacy = 'legacy';
}
