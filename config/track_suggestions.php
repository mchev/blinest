<?php

/**
 * Player track suggestions for public rooms: automatic matching, auto-acceptance and moderation queue.
 */
return [

    /*
    | Matches scoring below this value are not proposed to moderators (status "not found").
    */
    'review_min_match_score' => (int) env('TRACK_SUGGESTIONS_REVIEW_MIN_SCORE', 60),

    'auto_accept' => [

        'enabled' => (bool) env('TRACK_SUGGESTIONS_AUTO_ACCEPT', true),

        /*
        | Only these room slugs may receive tracks without a moderator: rooms whose answers are plain
        | "artist / title" from the catalogue. Themed rooms (films, series, games, classical) always need a human.
        */
        'room_slugs' => [
            'chanson-francaise',
            'electro',
            'jazz',
            'k-pop',
            'metal',
            'pop',
            'quiz-general',
            'rap-rnb',
            'rap-fr',
            'rock',
            'annees-70',
            'annees-80',
            'annees-90',
            'annees-2000',
            'annees-2010',
            'annees-2020',
            'love',
            'tiktok-hits',
        ],

        'min_match_score' => (int) env('TRACK_SUGGESTIONS_AUTO_MIN_SCORE', 90),

        /*
        | Deezer "rank" (0 - 1,000,000). Blind tests need songs people know.
        */
        'min_popularity' => (int) env('TRACK_SUGGESTIONS_AUTO_MIN_POPULARITY', 400000),

        /*
        | Distinct players who asked for the song, unless one of them is trusted.
        */
        'min_requesters' => (int) env('TRACK_SUGGESTIONS_AUTO_MIN_REQUESTERS', 2),

        'trusted_min_level' => (int) env('TRACK_SUGGESTIONS_TRUSTED_MIN_LEVEL', 25),

        'daily_limit_per_playlist' => (int) env('TRACK_SUGGESTIONS_AUTO_DAILY_LIMIT', 15),
    ],

    /*
    | Deezer allows 50 requests / 5 seconds (10/s) per IP, shared with the game and the rest of the site.
    | Suggestions stay far below it: at most `requests_per_second` in total (player search included),
    | of which background work (queue workers, artisan commands) may use `background_requests_per_second`.
    */
    'deezer' => [
        'requests_per_second' => (int) env('TRACK_SUGGESTIONS_DEEZER_RPS', 2),
        'background_requests_per_second' => (int) env('TRACK_SUGGESTIONS_DEEZER_BACKGROUND_RPS', 1),
    ],

    'max_tracks_per_submission' => 10,

    'quality' => [

        /*
        | A track is flagged when it gets at least this many downvotes for one actionable reason
        | (sound quality, passage choice) since its last review.
        */
        'min_reason_downvotes' => (int) env('TRACK_QUALITY_MIN_REASON_DOWNVOTES', 3),

        /*
        | Precise reports (wrong or missing answer, off-topic, other with a comment) flag the track sooner.
        */
        'min_report_downvotes' => (int) env('TRACK_QUALITY_MIN_REPORT_DOWNVOTES', 1),

        /*
        | A track found by less than this share of players, over enough players, is flagged as "almost never found".
        */
        'min_find_rate' => 0.05,

        /*
        | Players needed before the find rate is trusted (difficulty and flags).
        */
        'min_players_for_stats' => (int) env('TRACK_QUALITY_MIN_PLAYERS', 30),

        /*
        | Find rate thresholds for the automatic difficulty (0 easy, 1 medium, 2 difficult, 3 expert).
        */
        'difficulty_find_rates' => [
            0 => 0.50,
            1 => 0.30,
            2 => 0.15,
        ],
    ],
];
