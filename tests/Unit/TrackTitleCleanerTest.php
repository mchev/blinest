<?php

namespace Tests\Unit;

use App\Services\Tracks\TrackTitleCleaner;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TrackTitleCleanerTest extends TestCase
{
    #[DataProvider('titles')]
    public function test_it_removes_release_noise_only(string $title, string $expected): void
    {
        $this->assertSame($expected, (new TrackTitleCleaner)->clean($title));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function titles(): array
    {
        return [
            'dash remaster suffix' => ['Who Wants to Live Forever - Remastered 2011', 'Who Wants to Live Forever'],
            'dash radio edit' => ['Titanium - Radio Edit', 'Titanium'],
            'parenthesised remaster' => ['Bohemian Rhapsody (Remastered 2011)', 'Bohemian Rhapsody'],
            'bracketed deluxe' => ['Hello [Deluxe Edition]', 'Hello'],
            'dash live suffix' => ['Hey Jude - Live At Wembley', 'Hey Jude'],
            'featuring kept' => ['Starlight (feat. Mani Hoffman)', 'Starlight (feat. Mani Hoffman)'],
            'meaningful dash kept' => ['Ce rêve bleu - Aladdin', 'Ce rêve bleu - Aladdin'],
            'title made of noise is not emptied' => ['Mono', 'Mono'],
        ];
    }
}
