<?php

use Illuminate\Support\Str;

if (! function_exists('pusher')) {
    function pusher()
    {
        return new Pusher\Pusher(
            config('broadcasting.connections.pusher.key'),
            config('broadcasting.connections.pusher.secret'),
            config('broadcasting.connections.pusher.app_id'),
            config('broadcasting.connections.pusher.options'),
        );
    }
}

if (! function_exists('sanitizeString')) {
    /**
     * Normalizes an answer or a guess: lowercase ASCII words, no parentheses, numbers as digits, no articles,
     * stylized letters spelled out ("P!nk" is "pink", "Ke$ha" is "kesha").
     * Numbers and articles are replaced as whole words only ("punk" must not become "p1k").
     */
    function sanitizeString($string)
    {
        // Remove all between parenthesis (including nested parentheses)
        while (preg_match("/\([^()]*\)/", $string)) {
            $string = preg_replace("/\([^()]*\)/", '', $string);
        }
        // Remove any remaining opening or closing parentheses
        $string = str_replace(['(', ')'], '', $string);

        // Stylized letters would be dropped by the slug ("P!nk" would become "pnk", "Ke$ha" "keha")
        $string = preg_replace('/(?<=\p{L})!(?=\p{L})/u', 'i', $string);
        $string = preg_replace('/\$(?=\p{L})|(?<=\p{L})\$/u', 's', $string);

        // Slugify to clean special characters ("&" becomes "and")
        $string = Str::slug($string, ' ');

        // Replace text numbers to numeric numbers
        $string = replaceNumbers($string);

        // Remove articles
        $string = preg_replace('/\b(?:the|and|et)\b/', '', $string);

        return trim((string) preg_replace('/ {2,}/', ' ', $string));
    }
}

if (! function_exists('translations')) {
    function translations($json)
    {
        if (! file_exists($json)) {
            return [];
        }

        return json_decode(file_get_contents($json), true);
    }
}

if (! function_exists('formatVoteNumbers')) {
    function formatVoteNumbers(int $votes)
    {
        return ($votes >= 1000) ? round($votes / 1000, 1).'k' : $votes;
    }
}

if (! function_exists('replaceNumbers')) {
    function replaceNumbers(string $string)
    {
        $numbers = [
            'un' => '1', 'one' => '1', 'deux' => '2', 'trois' => '3', 'quatre' => '4', 'cinq' => '5', 'six' => '6',
            'sept' => '7', 'huit' => '8', 'neuf' => '9', 'dix' => '10', 'vingt' => '20', 'trente' => '30',
            'quarante' => '40', 'cinquante' => '50', 'fifty' => '50', 'soixante' => '60', 'soixantedix' => '70',
            'quatrevingt' => '80', 'quatrevingtdix' => '90', 'cent' => '100', 'mille' => '1000',
        ];

        return preg_replace_callback('/\b[a-z]+\b/', fn (array $word) => $numbers[$word[0]] ?? $word[0], $string);
    }
}
