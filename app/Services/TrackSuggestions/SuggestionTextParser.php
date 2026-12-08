<?php

namespace App\Services\TrackSuggestions;

use Illuminate\Support\Str;

/**
 * Extracts track search queries from a free-text suggestion ("Artiste - Titre" lines, labelled
 * "Artiste : X / Titre : Y" blocks, "Artiste : titre 1, titre 2" lists) and tells whether the
 * text also carries a message meant for moderators.
 */
class SuggestionTextParser
{
    private const MAX_QUERIES = 30;

    private const SEPARATOR_PATTERN = '/\s+[-–—]+\s+|\s*-{2,}\s*|\s+\/\s+|\s+·\s+|\s*\|\s*|\s+:\s+|\s*["«»“”]\s*/u';

    private const ARTIST_LABEL_PATTERN = '/^\s*(?:artistes?|artists?|interpr[eè]tes?|groupe|chanteu(?:r|se))\s*[:=]\s*(.+)$/iu';

    private const TITLE_LABEL_PATTERN = '/^\s*(?:titres?|titles?|chansons?|morceau|son)\s*[:=]\s*(.+)$/iu';

    private const LEADING_NOISE_PATTERN = '/^(?:[\s\-\*•·>]+|\d{1,2}\s*[\.\)]\s*|(?:bonjour|bonsoir|salut|coucou|hello|hey|hi)\b[\s,!\.]*|(?:petites?\s+)?suggestions?\s*[:!]?\s*|je\s+(?:vous\s+)?(?:propose|sugg[eè]re)s?\s*:?\s*|(?:pourriez|pouvez)[\s-]vous\s+ajouter\s*:?\s*|(?:il\s+manque|ajouter|ajout)\s*:?\s*)+/iu';

    private const TRAILING_NOISE_PATTERN = '/(?:[,;\.!]\s*merci\b|\s+merci\s+(?:beaucoup|bcp|d\'avance|par\s+avance|[àa]\s+vous|pour)\b|[\s,;\.!]+(?:svp|stp|s\'il\s+(?:vous|te)\s+pla[iî]t)\b).*$/iu';

    private const PROSE_WORDS = [
        'je', 'j', 'tu', 'vous', 'nous', 'est', 'suis', 'pas', 'que', 'qui', 'pour', 'mais', 'donc', 'car',
        'ca', 'ce', 'cette', 'mon', 'ton', 'ma', 'ta', 'mes', 'tes', 'il', 'elle', 'on', 'y', 'avoir', 'peux',
        'faut', 'serait', 'bien', 'aussi', 'quand', 'comme', 'plus', 'tres', 'bisous', 'bizettes', 'te', 'viens',
        'voici', 'espere', 'merci', 'propose', 'suggere', 'suggerer', 'ajouter', 'svp', 'stp',
    ];

    public function parse(string $text): ParsedSuggestion
    {
        $text = trim(str_replace(["\r\n", "\r", "\u{200B}"], ["\n", "\n", ''], $text));
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $line) => $line !== ''));
        $lines = $this->splitInlineLists($lines);

        [$queries, $lines] = $this->extractLabelledPairs($lines);

        if ($queries === [] && $this->isArtistThenTitle($lines)) {
            return new ParsedSuggestion(queries: [$lines[0].' - '.$lines[1]], hasMessage: false);
        }

        $proseLines = 0;
        $requireSeparator = $this->someLineHasSeparator($lines);

        foreach ($lines as $line) {
            $lineQueries = $this->queriesFromLine($line, $requireSeparator);

            if ($lineQueries === null) {
                $proseLines += $this->isProse($line) ? 1 : 0;

                continue;
            }

            array_push($queries, ...$lineQueries);
        }

        $queries = array_slice(array_values(array_unique($queries)), 0, self::MAX_QUERIES);

        return new ParsedSuggestion(
            queries: $queries,
            hasMessage: $queries === [] || $proseLines > 0,
        );
    }

    /**
     * @param  list<string>  $lines
     * @return array{0: list<string>, 1: list<string>}
     */
    private function extractLabelledPairs(array $lines): array
    {
        $queries = [];
        $remaining = [];
        $pendingArtist = null;
        $pendingTitle = null;

        foreach ($lines as $line) {
            if (preg_match(self::ARTIST_LABEL_PATTERN, $line, $match)) {
                $pendingArtist = trim($match[1]);
            } elseif (preg_match(self::TITLE_LABEL_PATTERN, $line, $match)) {
                $pendingTitle = trim($match[1]);
            } else {
                $remaining[] = $line;

                continue;
            }

            if ($pendingArtist !== null && $pendingTitle !== null) {
                $queries[] = $pendingArtist.' - '.$pendingTitle;
                $pendingArtist = $pendingTitle = null;
            }
        }

        foreach ([$pendingArtist, $pendingTitle] as $orphan) {
            if ($orphan !== null) {
                $remaining[] = $orphan;
            }
        }

        return [$queries, $remaining];
    }

    /**
     * @return list<string>|null null when the line does not look like a track reference
     */
    private function queriesFromLine(string $line, bool $requireSeparator): ?array
    {
        if (preg_match('/^\W*merci\b/iu', $line)) {
            return null;
        }

        $line = trim(preg_replace(self::LEADING_NOISE_PATTERN, '', $line) ?? $line);
        $line = trim(preg_replace(self::TRAILING_NOISE_PATTERN, '', $line) ?? $line, " \t,;.!\"'«»");

        if ($line === '' || mb_strlen($line) > 120 || str_contains($line, '?') || str_contains($line, 'http')) {
            return null;
        }

        if ($this->isProse($line)) {
            return null;
        }

        if (preg_match('/^([^:,]{2,40})\s*:\s*(.+,.+)$/u', $line, $match)) {
            return $this->artistWithTitles($match[1], $match[2]);
        }

        $parts = array_values(array_filter(
            array_map('trim', preg_split(self::SEPARATOR_PATTERN, $line) ?: []),
            fn (string $part) => $part !== '',
        ));

        $wordCount = count(preg_split('/\s+/u', $line) ?: []);

        if (count($parts) >= 2 && count($parts) <= 3 && $wordCount <= 16) {
            return [implode(' - ', $parts)];
        }

        if (! $requireSeparator && count($parts) === 1 && $wordCount >= 2 && $wordCount <= 8) {
            return [$line];
        }

        return null;
    }

    /**
     * "A - X / B - Y ; C - Z" written on one line becomes one line per track.
     *
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function splitInlineLists(array $lines): array
    {
        $result = [];

        foreach ($lines as $line) {
            $segments = array_values(array_filter(array_map('trim', preg_split('/\s+\/\s+|\s*;\s*/u', $line) ?: [])));
            $dashed = array_filter($segments, fn (string $segment) => preg_match('/\s[-–—]\s/u', $segment) === 1);

            if (count($segments) >= 2 && count($dashed) === count($segments)) {
                array_push($result, ...$segments);
            } else {
                $result[] = $line;
            }
        }

        return $result;
    }

    /**
     * A two-line message such as "Ninho\nMILS 3".
     *
     * @param  list<string>  $lines
     */
    private function isArtistThenTitle(array $lines): bool
    {
        if (count($lines) !== 2) {
            return false;
        }

        foreach ($lines as $line) {
            $words = count(preg_split('/\s+/u', $line) ?: []);

            if ($words > 6 || preg_match(self::SEPARATOR_PATTERN, $line) || $this->isProse($line) || str_contains($line, '?')) {
                return false;
            }
        }

        return true;
    }

    /**
     * When a message lists "Artiste - Titre" lines, its other lines are greetings or comments, not tracks.
     *
     * @param  list<string>  $lines
     */
    private function someLineHasSeparator(array $lines): bool
    {
        foreach ($lines as $line) {
            if (preg_match(self::SEPARATOR_PATTERN, $line) && ! $this->isProse($line)) {
                return true;
            }
        }

        return false;
    }

    /**
     * "Cat Stevens : Father & Son, Wild World" => ["Cat Stevens - Father & Son", "Cat Stevens - Wild World"].
     *
     * @return list<string>
     */
    private function artistWithTitles(string $artist, string $titles): array
    {
        $artist = trim($artist);

        return collect(explode(',', $titles))
            ->map(fn (string $title) => trim($title, " \t.;"))
            ->filter(fn (string $title) => $title !== '' && mb_strlen($title) <= 80)
            ->map(fn (string $title) => $artist.' - '.$title)
            ->values()
            ->all();
    }

    private function isProse(string $line): bool
    {
        $words = preg_split('/[^a-z]+/', Str::lower(Str::ascii($line))) ?: [];
        $proseWords = count(array_intersect($words, self::PROSE_WORDS));

        return $proseWords >= 3 || ($proseWords >= 2 && count($words) >= 10) || count($words) > 20;
    }
}
