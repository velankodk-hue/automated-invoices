<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | e-conomic API
    |--------------------------------------------------------------------------
    |
    | The app secret token identifies this integration. The agreement grant
    | token belongs to the customer's agreement and is stored encrypted in
    | economic_agreements (Settings → e-conomic connection); the env value is
    | only a local fallback, used when no agreement row exists.
    |
    */

    'app_secret_token' => env('ECONOMIC_APP_SECRET_TOKEN'),

    'agreement_grant_token' => env('ECONOMIC_AGREEMENT_GRANT_TOKEN'),

    'rest_base_url' => env('ECONOMIC_REST_BASE_URL', 'https://restapi.e-conomic.com'),

    // The web app's page for a draft invoice; {number} is the draft number. Empty hides "Open in
    // e-conomic". Check it on the agreement in use: e-conomic may change its web URLs.
    'web_draft_url' => env('ECONOMIC_WEB_DRAFT_URL', 'https://secure.e-conomic.com/sales/invoicing/drafts/{number}'),

    'openapi_base_url' => env('ECONOMIC_OPENAPI_BASE_URL'),

    // Seconds.
    'timeout' => (int) env('ECONOMIC_TIMEOUT', 15),

    'connect_timeout' => (int) env('ECONOMIC_CONNECT_TIMEOUT', 5),

    /*
    | Retries happen only for connection errors, 429 and 5xx (a POST only when e-conomic
    | surely didn't act: 429 or a connection that never opened). A web request gets short
    | limits so a page never hangs; console commands and queued jobs can wait longer.
    */
    'limits' => [
        'web' => [
            'retries' => 1,
            'max_retry_after_seconds' => 5,
            'max_rate_limit_wait_seconds' => 5,
        ],
        'background' => [
            'retries' => (int) env('ECONOMIC_RETRIES', 3),
            'max_retry_after_seconds' => 60,
            'max_rate_limit_wait_seconds' => 30,
        ],
    ],

    // First backoff in milliseconds; doubled per attempt, plus up to the same again as jitter.
    'retry_base_ms' => (int) env('ECONOMIC_RETRY_BASE_MS', 500),

    // Shared by web requests and jobs (the limiter lives in the cache store).
    'rate_limit_per_second' => (int) env('ECONOMIC_RATE_LIMIT_PER_SECOND', 5),

    'reference_cache_minutes' => (int) env('ECONOMIC_REFERENCE_CACHE_MINUTES', 60),

    'log_response_max_bytes' => 65_536,

    /*
    | Agreement numbers of the real books. Outside production every call is
    | refused when the connected agreement is one of these.
    */
    'production_agreements' => array_values(array_map(
        intval(...),
        array_filter(array_map(trim(...), explode(',', (string) env('ECONOMIC_PRODUCTION_AGREEMENTS', ''))), is_numeric(...)),
    )),

    'queue' => 'economic',

];
