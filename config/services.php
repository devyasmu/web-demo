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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // AI untuk menulis ulang berita impor (API format OpenAI). Kosongkan key untuk mematikan AI.
    'sumopod' => [
        'key' => env('SUMOPOD_API_KEY'),
        'base_url' => env('SUMOPOD_BASE_URL', 'https://ai.sumopod.com/v1'),
        'model' => env('SUMOPOD_MODEL', 'claude-haiku-5-5'),
        'max_tokens' => (int) env('SUMOPOD_MAX_TOKENS', 2500),
        // "none" mematikan proses berpikir model (token berpikir ikut dibayar). Kosongkan bila model menolaknya.
        'reasoning_effort' => env('SUMOPOD_REASONING_EFFORT', 'none'),
    ],

];
