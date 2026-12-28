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

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    'billingo' => [
        'api_key' => env('BILLINGO_API_KEY'),
        'block_id' => env('BILLINGO_BLOCK_ID'),
    ],

    'ha' => [
        'ssl_verify' => env('HA_SSL_VERIFY', true),
    ],

    // Okosotthon-tervező (külön app). Az Access-azonosító csak a Cloudflare mögötti címhez kell.
    'tervezo' => [
        'url' => env('TERVEZO_URL'),
        'secret' => env('TERVEZO_SECRET'),
        'access_id' => env('TERVEZO_ACCESS_ID'),
        'access_secret' => env('TERVEZO_ACCESS_SECRET'),
    ],

    // Fizetési emlékeztetők: hány nappal a határidő előtt / után menjen levél
    'emlekeztetok' => [
        'napok_elotte' => env('EMLEKEZTETOK_NAPOK_ELOTTE', '3,1'),
        'napok_utana' => env('EMLEKEZTETOK_NAPOK_UTANA', '1,7,14'),
    ],

];
