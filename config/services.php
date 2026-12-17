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

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
        'fallback_models' => array_values(array_filter(
            array_map('trim', explode(',', (string) env('GEMINI_FALLBACK_MODELS', '')))
        )),
        'cooldown_seconds' => (int) env('GEMINI_MODEL_COOLDOWN_SECONDS', 60),
        'max_model_attempts' => (int) env('GEMINI_MAX_MODEL_ATTEMPTS', 3),
        'endpoint' => env('GEMINI_ENDPOINT', 'https://generativelanguage.googleapis.com/v1beta/interactions'),
        'api_revision' => env('GEMINI_API_REVISION', '2026-05-20'),
        'thinking_level' => trim((string) env('GEMINI_THINKING_LEVEL', 'low')),
        'timeout' => (int) env('GEMINI_TIMEOUT', 8),
    ],

    'whatsapp' => [
        'admin_number' => env('WHATSAPP_ADMIN_NUMBER', '6285785180423'),
        'kasir_number' => env('WHATSAPP_KASIR_NUMBER', env('WHATSAPP_ADMIN_NUMBER', '6285785180423')),
    ],

    'nominatim' => [
        'endpoint' => env('NOMINATIM_ENDPOINT', 'https://nominatim.openstreetmap.org/reverse'),
        'user_agent' => env('NOMINATIM_USER_AGENT', 'MAZSEH-Rental/1.0'),
        'timeout' => (int) env('NOMINATIM_TIMEOUT', 5),
    ],

];
