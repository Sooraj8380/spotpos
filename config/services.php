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

    'razorpay' => [
        'mode' => env('RAZORPAY_MODE', 'test'),
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base_url' => env('RAZORPAY_BASE_URL', 'https://api.razorpay.com/v1'),
    ],

    'printer' => [
        'driver' => env('PRINTER_DRIVER', 'log'),
        'name' => env('PRINTER_NAME', 'POS-80'),
        'connection' => env('PRINTER_CONNECTION', 'network'),
        'ip' => env('PRINTER_IP', '192.168.1.100'),
        'port' => (int) env('PRINTER_PORT', 9100),
        'paper_width' => (int) env('PRINTER_PAPER_WIDTH', 80),
        'auto_print' => env('PRINTER_AUTO_PRINT', false),
    ],

    'stall_print' => [
        'secret' => env('STALL_PRINT_AGENT_SECRET'),
    ],

    'msg91' => [
        'enabled' => filter_var(env('MSG91_WHATSAPP_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'auth_key' => env('MSG91_AUTH_KEY'),
        'integrated_number' => '917736940405',
        'template_name' => 'event_order_confirmation',
        'template_language' => 'en',
        'namespace' => null,
        'default_country_code' => '91',
        'endpoint' => 'https://api.msg91.com/api/v5/whatsapp/whatsapp-outbound-message/bulk/',
        'send_for_non_event' => true,
        'timeout' => 10,
        'body_fields' => [
            'body_1' => 'token_number',
            'body_2' => 'ordered_at',
            'body_3' => 'event_name',
            'body_4' => 'items_names',
            'body_5' => 'total_products',
            'body_6' => 'total_amount',
        ],
    ],

];
