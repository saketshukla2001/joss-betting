<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'open_cricket' => [
        'key' => env('CRICKET_API_KEY'),
        'base_url' => env('CRICKET_API_BASE_URL', 'https://opencricketapi.com/v1/'),
        'timeout' => (int) env('CRICKET_API_TIMEOUT', 10),
    ],

    'cricbuzz' => [
        'host' => env('RAPIDAPI_HOST', 'cricbuzz-cricket.p.rapidapi.com'),
        'key' => env('RAPIDAPI_KEY'),
        'base_url' => env('CRICBUZZ_API_BASE_URL', 'https://cricbuzz-cricket.p.rapidapi.com'),
        'timeout' => (int) env('CRICBUZZ_API_TIMEOUT', 15),
        'throttle_ms' => (int) env('CRICBUZZ_THROTTLE_MS', 1600),
        'retry_backoff_ms' => (int) env('CRICBUZZ_RETRY_BACKOFF_MS', 1500),
        'board_ttl' => (int) env('CRICBUZZ_BOARD_TTL', 60),
        'match_ids' => [
            165061 => 'UP vs Jharkhand',
            165080 => 'Odisha vs Goa',
            177178 => 'Pakistan A vs India A',
            175840 => 'Ireland A vs Zimbabwe A',
            175240 => 'Abu Dhabi Knight Riders vs Dubai Capitals',
            161285 => 'New Zealand vs India',
        ],
    ],

    'cricket' => [
        // Comma-separated user ids. Only these accounts skip the wallet on a demo match.
        // Role is ignored. An empty list charges every account, including admins.
        'demo_wallet_exempt_user_ids' => array_values(array_filter(array_map(
            static fn ($id) => (int) trim((string) $id),
            explode(',', (string) env('CRICKET_DEMO_WALLET_EXEMPT_USER_IDS', ''))
        ))),
    ],

    'cricket_ai' => [
        'key' => env('CRICKET_AI_API_KEY'),
        'url' => env('CRICKET_AI_URL', 'https://api.openai.com/v1/chat/completions'),
        'model' => env('CRICKET_AI_MODEL', 'gpt-4o-mini'),
        'timeout' => (int) env('CRICKET_AI_TIMEOUT', 12),
    ],

    'sportmonks' => [
        'cricket_key' => env('SPORTMONKS_CRICKET_KEY', env('CRICKET_API_KEY')),
        'cricket_base_url' => env('SPORTMONKS_CRICKET_BASE_URL', 'https://cricket.sportmonks.com/api/v2.0'),
        'cricket_timeout' => (int) env('SPORTMONKS_CRICKET_TIMEOUT', 10),
    ],

    /*
    | cricketliveapi.com. Read-only live scores, scorecards, commentary, squads
    | and fantasy points. The token is sent as "Authorization: Bearer" exactly as
    | the published curl examples show, and never appears in a log line.
    |
    | Quota: plans start at 100 calls/day and 5 requests/minute, so the sync is
    | cache-first and refuses to spend more than the daily budget below.
    */
    'cricketliveapi' => [
        'key' => env('PAID_API_CRICKET_KEY'),
        'base_url' => env('CRICKETLIVEAPI_BASE_URL', 'https://cricketliveapi.com/api/v1'),
        'timeout' => (int) env('CRICKETLIVEAPI_TIMEOUT', 15),
        'connect_timeout' => (int) env('CRICKETLIVEAPI_CONNECT_TIMEOUT', 5),
        // Minimum seconds between two polls, regardless of the schedule.
        'poll_seconds' => (int) env('CRICKETLIVEAPI_POLL_SECONDS', 120),
        // How many live matches may pull a scorecard per poll (1 call each).
        'detail_limit' => (int) env('CRICKETLIVEAPI_DETAIL_LIMIT', 2),
        // Hard stop for calls per calendar day, kept under the plan allowance.
        'daily_budget' => (int) env('CRICKETLIVEAPI_DAILY_BUDGET', 900),
        'backoff_seconds' => (int) env('CRICKETLIVEAPI_BACKOFF_SECONDS', 300),
        // Upcoming fixtures come from /cricket/matches/upcoming. They change
        // slowly, so this poll is far cheaper than the live one.
        'schedule_seconds' => (int) env('CRICKETLIVEAPI_SCHEDULE_SECONDS', 900),
        // Fetch commentary text per live match. Off by default: it costs one
        // call per match and is display-only, never used for settlement.
        'commentary' => (bool) env('CRICKETLIVEAPI_COMMENTARY', false),
    ],

    'api_cricket' => [
        'key' => env('API_CRICKET_API_KEY'),
        'base_url' => env('API_CRICKET_BASE_URL', 'https://apiv2.api-cricket.com/cricket/'),
        // Documented client timeouts are 30s overall and 5s to connect.
        // The docs do not publish a request quota, so polling stays at one
        // livescore call per minute and one events call every five minutes.
        'timeout' => (int) env('API_CRICKET_TIMEOUT', 30),
        'connect_timeout' => (int) env('API_CRICKET_CONNECT_TIMEOUT', 5),
        'poll_seconds' => (int) env('API_CRICKET_POLL_SECONDS', 50),
        'events_seconds' => (int) env('API_CRICKET_EVENTS_SECONDS', 300),
        'backoff_seconds' => (int) env('API_CRICKET_BACKOFF_SECONDS', 300),
    ],

];
