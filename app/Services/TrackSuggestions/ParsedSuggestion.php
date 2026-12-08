<?php

namespace App\Services\TrackSuggestions;

final readonly class ParsedSuggestion
{
    /**
     * @param  list<string>  $queries  Track search queries found in the text
     * @param  bool  $hasMessage  Whether the text also contains something a moderator should read
     */
    public function __construct(
        public array $queries,
        public bool $hasMessage,
    ) {}
}
