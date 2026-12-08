<?php

namespace Tests\Unit;

use App\Services\TrackSuggestions\SuggestionTextParser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuggestionTextParserTest extends TestCase
{
    /**
     * @param  list<string>  $expectedQueries
     */
    #[DataProvider('suggestions')]
    public function test_it_extracts_track_queries(string $text, array $expectedQueries, bool $expectedHasMessage): void
    {
        $parsed = (new SuggestionTextParser)->parse($text);

        $this->assertSame($expectedQueries, $parsed->queries);
        $this->assertSame($expectedHasMessage, $parsed->hasMessage);
    }

    /**
     * @return array<string, array{0: string, 1: list<string>, 2: bool}>
     */
    public static function suggestions(): array
    {
        return [
            'dash separated lines with greeting and thanks' => [
                "Bonjour !\nSade - Smooth Operator\n2. Daft Punk -- Around the World\nmerci à vous ♥",
                ['Sade - Smooth Operator', 'Daft Punk - Around the World'],
                false,
            ],
            'labelled artist and title' => [
                "Artiste : The Rose\nTitre : Definition of ugly is",
                ['The Rose - Definition of ugly is'],
                false,
            ],
            'several tracks on one line' => [
                'i-dle - Good Thing / Jin - Don\'t Say You Love Me',
                ['i-dle - Good Thing', 'Jin - Don\'t Say You Love Me'],
                false,
            ],
            'artist followed by a list of titles' => [
                'Cat Stevens : Father & Son, Wild world',
                ['Cat Stevens - Father & Son', 'Cat Stevens - Wild world'],
                false,
            ],
            'artist then title on two lines' => [
                "Ninho\nMILS 3",
                ['Ninho - MILS 3'],
                false,
            ],
            'english title starting like a thank you is kept' => [
                'Yubin - Thank U Soooo Much',
                ['Yubin - Thank U Soooo Much'],
                false,
            ],
            'personal message without tracks' => [
                "Coucou, je viens de passer en rock et j'ai vu que tu avais joué, j'espère que tu vas bien. Bises",
                [],
                true,
            ],
            'tracks with a comment for moderators' => [
                "Louane - Secret\nPourriez-vous aussi retirer les doublons, ils reviennent souvent dans la playlist ?",
                ['Louane - Secret'],
                true,
            ],
        ];
    }
}
