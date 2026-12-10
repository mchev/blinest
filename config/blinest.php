<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Homepage hidden category IDs
    |--------------------------------------------------------------------------
    |
    | Public rooms in these categories are omitted from the default official
    | rooms list (e.g. seasonal events). They remain accessible via the
    | category filter.
    |
    */

    'homepage_hidden_category_ids' => array_values(array_filter(array_map(
        'intval',
        explode(',', (string) env('BLINEST_HOMEPAGE_HIDDEN_CATEGORY_IDS', '5')),
    ))),

    /*
    |--------------------------------------------------------------------------
    | Community Discord invite
    |--------------------------------------------------------------------------
    */

    'discord_invite_url' => env('DISCORD_INVITE_URL', 'https://discord.gg/EN8bMKr2w'),

    /*
    |--------------------------------------------------------------------------
    | Synchronised track start
    |--------------------------------------------------------------------------
    |
    | A track is announced slightly before it starts, so every player gets the
    | event and loads the audio in time to hear the first note at the same
    | moment. Answers sent more than the tolerance before the start are refused.
    |
    */

    'track_start_lead_ms' => (int) env('BLINEST_TRACK_START_LEAD_MS', 1500),

    'early_answer_tolerance_ms' => 250,

];
