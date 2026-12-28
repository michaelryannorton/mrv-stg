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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Which service gives venues their coordinates (places:locate): census or geocodio.
    'places' => [
        'geocoder' => env('PLACES_GEOCODER', 'geocodio'),
    ],

    // Set per copy in that copy's .env.
    'geocodio' => [
        'key' => env('GEOCODIO_API_KEY'),
    ],

    // The status dashboard's health endpoint (App\Http\Controllers\StatusHealthController, route /_status/health).
    // Every value is set per copy in that copy's .env. Without a token hash the endpoint cannot be used.
    // The Holiday Light Tour (/holiday-lights): the organizers' public Google map, read by holiday:sync.
    'holiday_lights' => [
        // Off from 2026-12-24 (Michael): the section is hidden everywhere (pages 404, no links, no queue, no map refresh) until a new season.
        // For a new season set this to true with the three values below. The signups already received stay in the database.
        'enabled' => false,
        'map_id' => '1271VXsOAGisPrLUck-LcrLeks4gO42g',
        // The year of this season's tour, shown in the page titles and text. Change it, the close date and the map for a new season.
        'year' => 2026,
        // The last day signups are taken, in Pacific time.
        'signups_close' => '2026-12-23',
    ],

    'status_health' => [
        'token_hash' => env('STATUS_HEALTH_TOKEN_HASH'),
        'token_hash_next' => env('STATUS_HEALTH_TOKEN_HASH_NEXT'),
        'property' => env('STATUS_HEALTH_PROPERTY'),
        'environment' => env('STATUS_HEALTH_ENVIRONMENT'),
        'php_version' => env('STATUS_HEALTH_PHP_VERSION'),
        'database' => env('STATUS_HEALTH_DATABASE', true),
        'connections' => env('STATUS_HEALTH_DB_CONNECTIONS', ''),
        'scheduler' => env('STATUS_HEALTH_SCHEDULER', false),
        'scheduler_minutes' => env('STATUS_HEALTH_SCHEDULER_MINUTES', 1),
        'queue' => env('STATUS_HEALTH_QUEUE', false),
        'disabled_groups' => env('STATUS_HEALTH_DISABLED_GROUPS', ''),
        'status_dir' => env('STATUS_HEALTH_STATUS_DIR'),
        'heartbeats' => [
            'ingest_ics' => env('STATUS_HEALTH_HEARTBEAT_INGEST_ICS'),
        ],
    ],

    // Read-only access to this project's Healthchecks.io checks (2026-12-02). The key is a read-only API key made in
    // Healthchecks.io; it is set only in production's .env and is never printed or logged.
    'healthchecks' => [
        'api_key' => env('HEALTHCHECKS_API_KEY'),
        'base_url' => env('HEALTHCHECKS_BASE_URL', 'https://healthchecks.io/api/v3'),
    ],

    // The Weather Service asks a program to say whose it is; this is the name the station collector (api/cron/live_update.php) uses.
    'nws' => [
        'user_agent' => '(mojaverivervalley.org, MRV-weather-data-project)',
    ],
];
