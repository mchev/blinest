<?php

namespace Tests\Unit;

use App\Services\Tracks\TrackTitleCleaner;
use App\Services\TrackSuggestions\TrackMatcher;
use Tests\TestCase;

class TrackMatcherTest extends TestCase
{
    public function test_exact_request_scores_full_match(): void
    {
        $this->assertSame(100, $this->matcher()->score('ZAZ je veux', 'Zaz', 'Je veux'));
    }

    public function test_request_tolerates_typos_and_accents(): void
    {
        $this->assertGreaterThanOrEqual(90, $this->matcher()->score('Clifornication red hot chili peppers', 'Red Hot Chili Peppers', 'Californication'));
    }

    public function test_title_only_request_stays_below_auto_accept_threshold(): void
    {
        $score = $this->matcher()->score('La gadoue', 'Petula Clark', 'La gadoue');

        $this->assertLessThan(90, $score);
        $this->assertGreaterThanOrEqual(60, $score);
    }

    public function test_unrelated_track_scores_low(): void
    {
        $this->assertLessThan(60, $this->matcher()->score('ninho liasse', 'Lasse Arvidsson', 'Dormite, Mi Niño'));
    }

    public function test_match_key_ignores_featurings_and_release_noise(): void
    {
        $this->assertSame(
            $this->matcher()->matchKey('Pierre Garnier', 'Chaque seconde'),
            $this->matcher()->matchKey('Pierre Garnier feat. M. Pokora', 'Chaque Seconde (feat. M. Pokora) - Radio Edit'),
        );
    }

    private function matcher(): TrackMatcher
    {
        return new TrackMatcher(new TrackTitleCleaner);
    }
}
