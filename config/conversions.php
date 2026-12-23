<?php

declare(strict_types=1);

/*
 * Where the server reports real purchases for ad and analytics measurement. A platform is off
 * until its keys are set in .env. These are secrets: never return them from an endpoint.
 */
return [

    'currency' => 'BDT',

    'meta' => [
        'pixel_id' => env('META_PIXEL_ID'),
        'access_token' => env('META_CONVERSIONS_TOKEN'),
        'api_version' => env('META_API_VERSION', 'v25.0'),
        // While set, events only show under "Test events" and are not counted.
        'test_event_code' => env('META_TEST_EVENT_CODE'),
    ],

    'tiktok' => [
        'pixel_code' => env('TIKTOK_PIXEL_CODE'),
        'access_token' => env('TIKTOK_EVENTS_TOKEN'),
        'test_event_code' => env('TIKTOK_TEST_EVENT_CODE'),
        // Must be the name the browser tag sends, or TikTok counts the purchase twice. TikTok
        // retires PlaceAnOrder in 2027: change this on the day the tag changes to Purchase.
        'event_name' => env('TIKTOK_PURCHASE_EVENT', 'PlaceAnOrder'),
    ],

    // Set these only once the browser no longer sends "purchase" to GA4.
    'ga4' => [
        'measurement_id' => env('GA4_MEASUREMENT_ID'),
        'api_secret' => env('GA4_API_SECRET'),
    ],

];
