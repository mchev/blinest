<?php

namespace App\Enums;

use App\Models\Setting;
use Carbon\CarbonInterface;

/**
 * Controls the end-of-year festive decorations.
 *
 * Auto enables them from December 1st to January 6th (Epiphany).
 */
enum HolidayMode: string
{
    case Auto = 'auto';
    case On = 'on';
    case Off = 'off';

    public const SETTING_KEY = 'holiday_mode';

    public static function current(): self
    {
        return self::tryFrom((string) Setting::get(self::SETTING_KEY)) ?? self::Auto;
    }

    public function isActiveOn(CarbonInterface $date): bool
    {
        return match ($this) {
            self::On => true,
            self::Off => false,
            self::Auto => $date->month === 12 || ($date->month === 1 && $date->day <= 6),
        };
    }

    public function themeOn(CarbonInterface $date): ?HolidayTheme
    {
        return $this->isActiveOn($date) ? HolidayTheme::forDate($date) : null;
    }
}
