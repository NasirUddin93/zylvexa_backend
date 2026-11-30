<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Frontend API key
    |--------------------------------------------------------------------------
    |
    | Shared secret the Next.js website sends as a Bearer token when it forwards
    | contact and quote submissions. Generate one with `openssl rand -hex 32`
    | and set the same value as BACKEND_API_KEY in the frontend.
    |
    */

    'api_key' => env('FRONTEND_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Notification recipients
    |--------------------------------------------------------------------------
    |
    | Comma-separated mailboxes that are emailed when a new inquiry arrives.
    |
    */

    'notify' => array_values(array_filter(array_map('trim', explode(',', (string) env('INQUIRY_NOTIFY_EMAILS', ''))))),

];
