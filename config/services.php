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

    // Paynow Zimbabwe: one merchant account (id + integration key) per currency.
    'paynow' => [
        'accounts' => [
            'USD' => [
                'id' => env('PAYNOW_USD_ID'),
                'key' => env('PAYNOW_USD_KEY'),
            ],
        ],
    ],

    // WhatsApp Business Cloud API (Meta), used for WhatsApp job alerts. Alerts go
    // out as an approved template message with four body variables: the number
    // of new jobs, their titles on one line, the link to them, and the link to
    // change or stop the alert (docs/NEWSLETTER.md). Left empty, WhatsApp
    // subscribers are kept on the list and nothing is sent.
    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'template' => env('WHATSAPP_TEMPLATE'),
        'language' => env('WHATSAPP_TEMPLATE_LANG', 'en'),
        'version' => env('WHATSAPP_API_VERSION', 'v23.0'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
