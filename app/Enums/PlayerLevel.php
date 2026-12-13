<?php

namespace App\Enums;

/**
 * The level a player chooses, on the same scale as the track difficulty.
 */
enum PlayerLevel: int
{
    case Easy = 0;
    case Medium = 1;
    case Hard = 2;
    case Expert = 3;

    /**
     * @return list<int>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Key of the level in config/player_levels.php.
     */
    public function key(): string
    {
        return strtolower($this->name);
    }

    /**
     * The level may open a multiple choice.
     */
    public function hasChoices(): bool
    {
        return (bool) config("player_levels.levels.{$this->key()}.choices");
    }

    /**
     * Share of the track after which an assist shows, null when the level does not get it.
     *
     * @param  'hint'|'artist_letter'|'title_letter'  $assist
     */
    public function assistAt(string $assist): ?float
    {
        $share = config("player_levels.levels.{$this->key()}.{$assist}_at");

        return $share === null ? null : (float) $share;
    }
}
