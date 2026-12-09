<?php

declare(strict_types=1);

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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tenant_slug' => env('E_COMMERCE_TYPE', 'salamat-innovation'),

    /*
     * Shared secret sent as the X-Internal-Token header by trusted servers
     * (Next.js SSR/ISR, admin panel). Bypasses the API rate limiter and
     * authorises flushing the response cache.
     */
    'internal_api' => [
        'token' => env('INTERNAL_API_TOKEN'),
    ],

    'response_cache' => [
        'ttl' => (int) env('RESPONSE_CACHE_TTL', 300),
    ],
    'front_base_url' => env('FRONT_BASE_URL', 'https://salamatinnovation.com'),

    'reve_sms' => [
        'api_key' => env('REVE_SMS_API_KEY'),
        'secret_key' => env('REVE_SMS_SECRET_KEY'),
        'sender_id' => env('REVE_SMS_SENDER_ID'),
        'endpoint' => env('REVE_SMS_ENDPOINT', 'https://smpp.revesms.com:7790/sendtext'),
    ],

    /*
     * Social login. The storefront signs the customer in with the provider and sends the
     * resulting token to the API, so no redirect URL is needed. The Apple client ID is the
     * Services ID (web) or bundle ID (iOS) the ID tokens are issued to.
     */
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_REDIRECT_URI'),
    ],

    'apple' => [
        'client_id' => env('APPLE_CLIENT_ID'),
        'client_secret' => env('APPLE_CLIENT_SECRET'),
        'redirect' => env('APPLE_REDIRECT_URI'),
        'audiences' => array_filter(explode(',', (string) env('APPLE_EXTRA_AUDIENCES', ''))),
    ],

    // Whether guests must verify their phone with an SMS OTP before checking
    // out. Turn off (GUEST_CHECKOUT_OTP=false) while SMS delivery is broken;
    // the website reads it from GET /api/v1/customer/guest-checkout-config.
    'guest_checkout' => [
        'otp_required' => (bool) env('GUEST_CHECKOUT_OTP', true),
    ],

];
