<?php

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * Look of the end-of-year decorations: snow, then confetti once the New Year is near.
 */
enum HolidayTheme: string
{
    case Winter = 'winter';
    case NewYear = 'new_year';

    /**
     * New Year runs from December 31st to January 6th, when the season ends.
     */
    public static function forDate(CarbonInterface $date): self
    {
        $isNewYear = ($date->month === 12 && $date->day === 31)
            || ($date->month === 1 && $date->day <= 6);

        return $isNewYear ? self::NewYear : self::Winter;
    }
}
