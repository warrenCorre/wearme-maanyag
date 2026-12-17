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
        // Used by the chat only while the main model is overloaded or stalls. Empty means no second model.
        'fallback_model' => env('GEMINI_FALLBACK_MODEL'),
        // Google answers on both; IPv4 avoids slow IPv6 routes on some home connections. Use "v6" or "any" to change it.
        'ip_version' => env('GEMINI_IP_VERSION', 'v4'),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-001'),
        'allow_store_data' => env('GEMINI_ALLOW_STORE_DATA', false),
        'allow_conversation' => env('GEMINI_ALLOW_CONVERSATION', false),
        'demo_fake' => env('ASSISTANT_DEMO_FAKE', false),
    ],

];
