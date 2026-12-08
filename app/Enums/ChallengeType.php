<?php

namespace App\Enums;

/**
 * A challenge is a frozen set of excerpts that players answer asynchronously.
 *
 * Daily: the same excerpts for everyone, once per day.
 * Duel: two players, one shared link, each plays when they want.
 */
enum ChallengeType: string
{
    case Daily = 'daily';
    case Duel = 'duel';
}
