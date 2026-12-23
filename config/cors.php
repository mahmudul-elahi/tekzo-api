<?php

declare(strict_types=1);

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => [
        'http://localhost:3000',
        'http://localhost:3001',
        'http://localhost:3100',
        'https://salamatinnovation.com',
        'https://www.salamatinnovation.com',
        'https://tekzo.com.bd',
        'https://www.tekzo.com.bd',
    ],

    // Local development only: the website opened through the dev machine's LAN address.
    'allowed_origins_patterns' => env('APP_ENV') === 'local'
        ? ['#^http://192\.168\.\d{1,3}\.\d{1,3}:3000$#']
        : [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,
];
