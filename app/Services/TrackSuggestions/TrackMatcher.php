<?php

namespace App\Services\TrackSuggestions;

use App\Services\Tracks\TrackTitleCleaner;
use Illuminate\Support\Str;

/**
 * Compares a free-text request with a catalogue track and builds dedupe keys.
 */
class TrackMatcher
{
    private const STOPWORDS = [
        'the', 'a', 'an', 'of', 'and', 'le', 'la', 'les', 'l', 'de', 'des', 'du', 'd', 'et', 'un', 'une',
        'feat', 'ft', 'featuring', 'x', 'vs', 'with', 'avec', 'by', 'par',
    ];

    private const ARTIST_SEPARATORS = '/\s*(?:,|&|\+|\bfeat\.?\b|\bft\.?\b|\bfeaturing\b|\bx\b|\bvs\.?\b|\bet\b|\band\b|·)\s*/iu';

    public function __construct(private TrackTitleCleaner $titleCleaner) {}

    /**
     * Confidence (0-100) that a free-text query designates the given artist and title.
     */
    public function score(string $query, string $artist, string $title): int
    {
        $queryTokens = $this->tokens($query);
        $titleTokens = $this->tokens($this->titleCleaner->clean($title));
        $artistTokens = $this->tokens($this->primaryArtist($artist));
        $allArtistTokens = $this->tokens($artist);

        if ($queryTokens === [] || $titleTokens === []) {
            return 0;
        }

        $titleCoverage = $this->coverage($titleTokens, $queryTokens);
        $artistCoverage = $artistTokens === [] ? 0.0 : $this->coverage($artistTokens, $queryTokens);
        $queryCoverage = $this->coverage($queryTokens, array_merge($titleTokens, $allArtistTokens));

        return (int) round(100 * (0.45 * $titleCoverage + 0.35 * $artistCoverage + 0.20 * $queryCoverage));
    }

    /**
     * Stable key identifying a song regardless of provider, album or release variant.
     */
    public function matchKey(string $artist, string $title): string
    {
        $key = implode(' ', $this->tokens($this->primaryArtist($artist)))
            .'|'
            .implode(' ', $this->tokens($this->titleCleaner->clean($title)));

        return Str::limit($key, 191, '');
    }

    public function primaryArtist(string $artist): string
    {
        $parts = preg_split(self::ARTIST_SEPARATORS, trim($artist)) ?: [];

        return trim($parts[0] ?? $artist);
    }

    /**
     * @return list<string>
     */
    public function tokens(string $value): array
    {
        $value = preg_replace('/[\(\[][^\)\]]*[\)\]]/u', ' ', $value) ?? $value;
        $value = Str::lower(Str::ascii($value));
        $value = str_replace(["'", '’'], '', $value);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;

        $tokens = array_filter(
            explode(' ', $value),
            fn (string $token) => $token !== '' && ! in_array($token, self::STOPWORDS, true),
        );

        return array_values(array_unique($tokens));
    }

    /**
     * Share of $needles found (allowing small typos) in $haystack.
     *
     * @param  list<string>  $needles
     * @param  list<string>  $haystack
     */
    private function coverage(array $needles, array $haystack): float
    {
        if ($needles === []) {
            return 0.0;
        }

        $found = 0;

        foreach ($needles as $needle) {
            foreach ($haystack as $candidate) {
                if ($this->tokensMatch($needle, $candidate)) {
                    $found++;

                    break;
                }
            }
        }

        return $found / count($needles);
    }

    private function tokensMatch(string $left, string $right): bool
    {
        if ($left === $right) {
            return true;
        }

        $shortest = min(strlen($left), strlen($right));

        if ($shortest < 4) {
            return false;
        }

        return levenshtein($left, $right) <= ($shortest >= 8 ? 2 : 1);
    }
}
