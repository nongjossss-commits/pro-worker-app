<?php

return [

    // Mobile app push notifications (Expo push service). No key needed.
    'expo_push' => [
        'enabled' => env('PUSH_NOTIFICATIONS_ENABLED', true),
    ],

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

    'resend' => [
        'key' => env('RESEND_KEY'),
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

    // ผู้ช่วย AI: กุญแจของเครื่อง AI ในออฟฟิศ (อย่างน้อย 32 ตัวอักษร) — ไม่ตั้ง = ปิดประตู
    'ai_hub' => [
        'key' => env('AI_HUB_KEY'),
    ],

    'python' => [
        'path' => env('PYTHON_PATH'),
    ],

];
