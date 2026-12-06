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

    /**
     * `url` is the address browsers reach, for the signing embed and the
     * editor link. The API may sit elsewhere, such as the Sail network.
     */
    'documenso' => [
        'url' => env('DOCUMENSO_URL'),
        'api_url' => env('DOCUMENSO_API_URL', env('DOCUMENSO_URL')),
        'token' => env('DOCUMENSO_API_TOKEN'),
        'webhook_secret' => env('DOCUMENSO_WEBHOOK_SECRET'),
    ],

    'canva' => [
        'client_id' => env('CANVA_CLIENT_ID'),
        'client_secret' => env('CANVA_CLIENT_SECRET'),
        'folder_id' => env('CANVA_FOLDER_ID'),
        'max_pending' => (int) env('CANVA_MAX_PENDING', 20),
    ],

    'notion' => [
        'token' => env('NOTION_API_TOKEN'),
        'database_id' => env('NOTION_DATABASE_ID'),
        'properties' => [
            'name' => env('NOTION_PROPERTY_NAME', 'Name'),
            'date' => env('NOTION_PROPERTY_DATE', 'Date'),
            'status' => env('NOTION_PROPERTY_STATUS', 'Status'),
            'options' => env('NOTION_PROPERTY_OPTIONS', 'Options'),
            'offer' => env('NOTION_PROPERTY_OFFER', 'Photobooth'),
            'prints' => env('NOTION_PROPERTY_PRINTS', 'Nombre de tirages'),
            'gallery_name' => env('NOTION_PROPERTY_GALLERY_NAME', 'Nom de la galerie'),
            'first_name' => env('NOTION_PROPERTY_FIRST_NAME', 'Prénom'),
            'email' => env('NOTION_PROPERTY_EMAIL', 'Mail'),
        ],
        'timeout' => (int) env('NOTION_TIMEOUT', 5),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'umami' => [
        'script_url' => env('UMAMI_SCRIPT_URL'),
        'website_id' => env('UMAMI_WEBSITE_ID'),
    ],

    'zoho' => [
        'client_id' => env('ZOHO_CLIENT_ID'),
        'client_secret' => env('ZOHO_CLIENT_SECRET'),
        'redirect' => env('ZOHO_REDIRECT_URI'),
    ],

];
