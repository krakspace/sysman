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
        'key' => env('AWS_ACCESS_KEY_ID', ''),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'master_v2' => [
        'base_url' => rtrim((string) env('MASTER_V2_BASE_URL', preg_replace('#/v1/master-data/?$#', '', (string) env('MASTER_DATA_BASE_URL', 'https://dev.rskm.id/master_v2/api'))), '/'),
        'client_id' => env('MASTER_V2_CLIENT_ID', env('MASTER_DATA_CLIENT_ID', env('client_id'))),
        'client_secret' => env('MASTER_V2_CLIENT_SECRET', env('MASTER_DATA_CLIENT_SECRET', env('client_secret'))),
        'timeout' => (int) env('MASTER_V2_TIMEOUT', env('MASTER_DATA_TIMEOUT', 15)),
        'cache_ttl' => (int) env('MASTER_V2_CACHE_TTL', 300),
        'ssl_verify' => filter_var(env('MASTER_V2_SSL_VERIFY', env('MASTER_DATA_SSL_VERIFY', true)), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
    ],

    'master_data' => [
        'base_url' => rtrim((string) env('MASTER_DATA_BASE_URL', rtrim((string) env('MASTER_V2_BASE_URL', 'https://dev.rskm.id/master_v2/api'), '/').'/v1/master-data'), '/'),
        'client_id' => env('MASTER_DATA_CLIENT_ID', env('MASTER_V2_CLIENT_ID', env('client_id'))),
        'client_secret' => env('MASTER_DATA_CLIENT_SECRET', env('MASTER_V2_CLIENT_SECRET', env('client_secret'))),
        'timeout' => (int) env('MASTER_DATA_TIMEOUT', env('MASTER_V2_TIMEOUT', 15)),
        'ssl_verify' => filter_var(env('MASTER_DATA_SSL_VERIFY', env('MASTER_V2_SSL_VERIFY', true)), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
    ],
];
