<?php

return [
    'truelayer' => [
        'id' => env('TRUELAYER_CLIENT_ID'),
        'secret' => env('TRUELAYER_CLIENT_SECRET'),
        'live' => env('TRUELAYER_LIVE', false),
        'providers' => env('TRUELAYER_PROVIDERS', 'uk-ob-all'),
    ],
    'inbox' => [
        'workspace' => env('INBOX_WORKSPACE_ID'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'address' => env('POSTMARK_INBOUND_ADDRESS'),
        'username' => env('POSTMARK_WEBHOOK_USERNAME'),
        'password' => env('POSTMARK_WEBHOOK_PASSWORD'),
        'server' => env('POSTMARK_SERVER_ID'),
        'postmark' => env('REMINDER_POSTMARK_API', false),
    ],

    'reminders' => [
        'email' => env('REMINDER_EMAIL_LIVE', false),
        'whatsapp' => env('REMINDER_WHATSAPP_LIVE', false),
        'phone_id' => env('WHATSAPP_PHONE_ID'),
        'token' => env('WHATSAPP_TOKEN'),
        'version' => env('WHATSAPP_VERSION', 'v27.0'),
        'template' => env('WHATSAPP_TEMPLATE', 'invoice_reminder'),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'model' => env('OPENAI_MODEL', 'gpt-4.1-mini'),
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

    'voice' => [
        'workspace' => env('VOICE_WORKSPACE_ID'),
        'sid' => env('TWILIO_ACCOUNT_SID'),
        'token' => env('TWILIO_AUTH_TOKEN'),
        'from' => env('TWILIO_VOICE_FROM'),
    ],
    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
