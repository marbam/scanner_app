<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'pushover' => [
        'token' => env('PUSHOVER_APP_TOKEN'),
        'user_key' => env('PUSHOVER_USER_KEY'),
    ],

    'cinema_webhook' => [
        'token' => env('CINEMA_WEBHOOK_TOKEN'),
    ],

    'ticketmaster' => [
        'key' => env('TICKETMASTER_API_KEY'),
    ],

    'steam' => [
        'key' => env('STEAM_API_KEY'),
        'steam_id' => env('STEAM_ID'),
    ],

    'itad' => [
        'key' => env('ITAD_API_KEY'),
        'country' => env('ITAD_COUNTRY', 'GB'),
        // Comma-separated ITAD shop IDs whose deals are ignored (list them with
        // GET api.isthereanydeal.com/service/shops/v1?country=GB). Default:
        // Epic Game Store (16, not a Steam copy) and GamesPlanet DE/FR/US (27, 28, 29,
        // foreign storefronts that may be region-locked or charge in EUR/USD).
        'exclude_shops' => env('ITAD_EXCLUDE_SHOPS', '16,27,28,29'),
    ],

    'tmdb' => [
        'key' => env('TMDB_API_KEY'),
    ],

];
