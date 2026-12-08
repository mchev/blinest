<?php

namespace App\Services\TrackSuggestions;

use App\Services\DTO\CatalogTrack;
use App\Services\MusicProviders\DeezerCatalog;
use App\Services\MusicProviders\Exceptions\ProviderException;

/**
 * Finds the catalogue track a free-text query most likely designates.
 */
class CatalogTrackResolver
{
    private const SEARCH_LIMIT = 10;

    public function __construct(
        private DeezerCatalog $catalog,
        private TrackMatcher $matcher,
    ) {}

    /**
     * @return array{track: CatalogTrack, score: int}|null
     *
     * @throws ProviderException
     */
    public function resolve(string $query): ?array
    {
        $searchQuery = preg_replace('/\s+[-–—:\/]\s+/u', ' ', $query) ?? $query;
        $best = null;

        foreach ($this->catalog->search($searchQuery, self::SEARCH_LIMIT) as $candidate) {
            if (! $candidate->playable) {
                continue;
            }

            $score = $this->matcher->score($query, $candidate->artistName, $candidate->trackName);

            if ($best === null
                || $score > $best['score']
                || ($score === $best['score'] && $candidate->popularity > $best['track']->popularity)
            ) {
                $best = ['track' => $candidate, 'score' => $score];
            }
        }

        return $best;
    }
}
