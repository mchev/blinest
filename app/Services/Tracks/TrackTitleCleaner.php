<?php

namespace App\Services\Tracks;

class TrackTitleCleaner
{
    /**
     * Words that mark a release variant rather than part of the song's name.
     */
    private const NOISE_PATTERN = '(?:re-?master(?:ed)?|radio\s+(?:edit|version|mix)|single\s+(?:edit|version)|album\s+version|original\s+(?:mix|version)|edit(?:ed)?\s+version|short\s+(?:edit|version)|extended\s+(?:mix|version)|mono|stereo|explicit|clean\s+version|bonus\s+track|deluxe(?:\s+edition)?|anniversary\s+edition|\d{4}\s+(?:mix|version|re-?master(?:ed)?))';

    /**
     * Suffix keywords that are noise when they follow a " - " separator (Spotify style "Song - Live at Wembley").
     */
    private const DASH_SUFFIX_PATTERN = '(?:'.self::NOISE_PATTERN.'|live\b|remix\b|mix\b|version\b|edit\b|acoustic\b|demo\b|instrumental\b|from\b|feat\.?\b|ft\.?\b|\d{4}\b)';

    /**
     * Removes release noise ("(Remastered 2011)", " - Radio Edit", "[Deluxe]"...) that players would otherwise have to type.
     *
     * Parenthesised featurings and other meaningful parentheses are kept: the answer checker already ignores parentheses.
     */
    public function clean(string $title): string
    {
        $cleaned = $title;

        $cleaned = preg_replace('/\s*[\(\[][^\)\]]*'.self::NOISE_PATTERN.'[^\)\]]*[\)\]]/iu', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/\s+[-–—]\s+[^-–—]*'.self::DASH_SUFFIX_PATTERN.'[^-–—]*$/iu', '', $cleaned) ?? $cleaned;
        $cleaned = trim(preg_replace('/\s{2,}/u', ' ', $cleaned) ?? $cleaned);

        return $cleaned === '' ? trim($title) : $cleaned;
    }
}
