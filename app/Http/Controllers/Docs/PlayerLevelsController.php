<?php

namespace App\Http\Controllers\Docs;

use App\Enums\PlayerLevel;
use App\Http\Controllers\Controller;
use App\Seo\DocsHead;
use Inertia\Inertia;
use Inertia\Response;

class PlayerLevelsController extends Controller
{
    public function __construct(private DocsHead $docsHead) {}

    /**
     * Help page of the player levels, its figures read from config/player_levels.php so it never drifts from the game.
     */
    public function index(): Response
    {
        $this->docsHead->applyPlayerLevels();

        return Inertia::render('docs/player-levels/Index', [
            'levels' => collect(PlayerLevel::cases())->map(fn (PlayerLevel $level) => [
                'value' => $level->value,
                'choices' => $level->hasChoices(),
                'hint_at' => config("player_levels.levels.{$level->key()}.hint_at"),
                'artist_letter_at' => config("player_levels.levels.{$level->key()}.artist_letter_at"),
                'title_letter_at' => config("player_levels.levels.{$level->key()}.title_letter_at"),
            ])->all(),
            'points' => config('player_levels.points'),
            'choicesCount' => (int) config('player_levels.choices.count'),
        ]);
    }
}
