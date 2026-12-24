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

    // --- MIDTRANS ---
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY', ''),
        'client_key' => env('MIDTRANS_CLIENT_KEY', ''),
        'is_production' => env('MIDTRANS_IS_PRODUCTION', false),
    ],

    // --- RAJAONGKIR ---
    'rajaongkir' => [
        'api_key' => env('RAJAONGKIR_API_KEY', ''),
        'base_url' => env('RAJAONGKIR_BASE_URL', 'https://rajaongkir.komerce.id/api/v1'),
        'origin_city_id' => env('RAJAONGKIR_ORIGIN_CITY_ID', 0),
    ],

    'tracking_17track' => [
        'api_key' => env('TRACKING_17TRACK_API_KEY', ''),
        'base_url' => env('TRACKING_17TRACK_BASE_URL', 'https://api.17track.net/track/v2.4'),
    ],

    'whatsapp' => [
        'cloud_api_version' => env('WHATSAPP_CLOUD_API_VERSION', 'v23.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
        'admin_phone' => env('WHATSAPP_ADMIN_PHONE', ''),
        'order_template' => env('WHATSAPP_ORDER_TEMPLATE', 'zocco_bean_order_alert'),
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'id'),
    ],

];
