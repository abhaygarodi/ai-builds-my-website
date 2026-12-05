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

    'gemini' => [
        // Never commit a key: set GEMINI_API_KEY in .env (GOOGLE_API_KEY in the shell also works).
        'key' => env('GEMINI_API_KEY', env('GOOGLE_API_KEY')),
        'model' => env('GEMINI_MODEL', 'gemini-flash-latest'),
        'fallback_model' => env('GEMINI_FALLBACK_MODEL', 'gemini-flash-lite-latest'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'timeout' => (int) env('GEMINI_TIMEOUT', 150),
        // Gemini 3.x "thinking" makes extraction slow; low is plenty for these tasks. Empty = model default.
        'thinking_level' => env('GEMINI_THINKING_LEVEL', 'low'),
    ],

    'research' => [
        'search_enabled' => (bool) env('WEB_SEARCH_ENABLED', true),
        'max_search_pages' => (int) env('WEB_SEARCH_MAX_PAGES', 4),
        'fetch_timeout' => (int) env('FETCH_TIMEOUT', 15),
        // Resolve hostnames before fetching so user-supplied links can't reach private networks (SSRF).
        'resolve_dns' => (bool) env('FETCH_RESOLVE_DNS', true),
        'user_agent' => env('FETCH_USER_AGENT', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
