<?php

namespace App\Enums;

/**
 * How a player found an answer in a room with player levels: it sets the share of the points they get.
 */
enum AnswerMode: string
{
    case Unaided = 'unaided';
    case Assisted = 'assisted';
    case Choices = 'choices';

    public function pointsShare(): float
    {
        return (float) config("player_levels.points.{$this->value}");
    }

    /**
     * The bonuses (first finders, speed) reward what the player knew alone.
     */
    public function earnsBonuses(): bool
    {
        return $this === self::Unaided;
    }
}
