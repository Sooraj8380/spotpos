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

];
