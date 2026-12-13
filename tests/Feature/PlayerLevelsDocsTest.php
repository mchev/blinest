<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PlayerLevelsDocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_help_page_shows_the_assists_and_points_the_game_uses(): void
    {
        config([
            'player_levels.levels.hard.hint_at' => 0.4,
            'player_levels.points.choices' => 0.6,
            'player_levels.choices.count' => 3,
        ]);

        $this->get(route('docs.player-levels'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('docs/player-levels/Index')
                ->has('levels', 4)
                ->where('levels.0.choices', true)
                ->where('levels.2.hint_at', 0.4)
                ->where('levels.3.hint_at', null)
                ->where('levels.3.artist_letter_at', null)
                ->where('points.choices', 0.6)
                ->where('choicesCount', 3));
    }

    public function test_the_help_page_title_is_translated(): void
    {
        $this->withSession(['locale' => 'fr'])
            ->get(route('docs.player-levels'))
            ->assertOk()
            ->assertSee('Niveaux de jeu : Facile, Intermédiaire, Difficile, Expert', false);

        $this->get(route('en.docs.player-levels'))
            ->assertOk()
            ->assertSee('Player levels: Easy, Intermediate, Hard, Expert', false);
    }
}
