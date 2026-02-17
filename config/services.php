<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | CRM / Plataforma de reservas externa
    |--------------------------------------------------------------------------
    |
    | Aquí configuramos la URL base y (opcionalmente) el token de acceso
    | para realizar la sincronización de edificios desde TuyaLaravel.
    |
    */

    'crm' => [
        'base_url' => env('CRM_BASE_URL'), // ej: https://mi-crm.com
        'token' => env('CRM_API_TOKEN'),   // si usas autenticación, opcional
    ],

];
