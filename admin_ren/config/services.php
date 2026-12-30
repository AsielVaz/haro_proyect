<?php

return [

    'kling' => [
        'driver' => env('KLING_DRIVER', 'desktop'),
        'cli_users' => array_map('trim', explode(',', (string) env('KLING_CLI_USERS', ''))),
        'node' => env('KLING_NODE', 'node'),
        'cli_script' => env('KLING_CLI_SCRIPT'),
        'worker_url' => env('KLING_WORKER_URL'),
        'worker_token' => env('KLING_WORKER_TOKEN'),
        'key' => env('KLING_API_KEY'),
        'media_origin' => env('KLING_MEDIA_ORIGIN'),
    ],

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

];
