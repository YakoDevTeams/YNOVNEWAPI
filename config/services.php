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

    'info_bip_api_key' => env('INFOBIP_API_KEY'),

    'infobip' => [
        'api_key' => env('INFOBIP_API_KEY'),
        'base_url' => env('INFOBIP_BASE_URL', 'https://api.infobip.com'),
        'sms_from' => env('INFOBIP_SMS_FROM', 'InfoSMS'),
        'whatsapp_from' => env('INFOBIP_WHATSAPP_FROM'),
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'yvon' => [
        // URL interne (serveur à serveur, sécurisé)
        'url'        => env('YVON_API_URL',      'https://yvon.yakoafricassur.com'),
        // URL publique exposée au widget et aux apps mobiles
        'public_url' => env('YVON_PUBLIC_URL',   'https://apimain.yakoafricassur.com'),
        'username'   => env('YVON_API_USER',     'demo'),
        'password'   => env('YVON_API_PASSWORD', 'yako2024'),
    ],

    'jeko' => [
        'base_url' => env('JEKO_BASE_URL', 'https://api.jeko.africa'),
        'store_id' => env('JEKO_STORE_ID'),
        'api_key' => env('JEKO_PARTNER_API_KEY'),
        'api_key_id' => env('JEKO_PARTNER_API_KEY_ID'),
        'webhook_secret' => env('JEKO_WEBHOOK_SECRET'),
    ],

    'wave' => [
        'api_key' => env('WAVE_API_KEY'),
        'base_url' => env('WAVE_BASE_URL', 'https://api.wave.com'),
        'webhook_secret' => env('WAVE_WEBHOOK_SECRET'),
    ],

    'auto_assign' => [
        'token' => env('AUTO_ASSIGN_TOKEN', 'fe8c40c17eaaef578163e54d21e8d36f535a7cb95348ed715927308c58c52tsd'),
    ],

    'deploy' => [
        'hook_token' => env('DEPLOY_HOOK_TOKEN'),
    ],

    'api' => [
        'encaissement_bis' => env('API_ENCAISSEMENT_BIS', 'https://api.yakoafricassur.com/oldweb/encaissement-bis'),
    ],

    'yako_tarification' => [
        'base_url' => env('YAKO_TARIFICATION_API_URL', 'https://api.yakoafricassur.com/enov'),
        'authorization' => env('YAKO_TARIFICATION_API_AUTHORIZATION'),
    ],

    'rnpp' => [
        'base_url' => env('RNPP_API_URL', 'https://kyc.rnpp-connect.ci'),
        'api_key' => env('RNPP_API_KEY'),
    ],

    'documents' => [
        'doc_path' => env('DOC_PATH'),
    ],

    'webdav' => [
        'url' => env('WEBDAV_URL'),
        'username' => env('WEBDAV_USERNAME'),
        'password' => env('WEBDAV_PASSWORD'),
    ],

    'signature' => [
        'api_webhook_key' => env('API_SIGN_WIDGET_WEBHOOK_KEY'),
        'allowed_document_hosts' => [
            'web.yakoafricassur.com',
            'yakoafricassur.com',
            'apimain.yakoafricassur.com',
        ],
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

];
