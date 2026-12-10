<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | e-conomic API
    |--------------------------------------------------------------------------
    |
    | The app secret token identifies this integration. The agreement grant
    | token belongs to the customer's agreement and is stored encrypted in the
    | database once the connection screen exists; the env value is only a
    | fallback for local development.
    |
    */

    'app_secret_token' => env('ECONOMIC_APP_SECRET_TOKEN'),

    'agreement_grant_token' => env('ECONOMIC_AGREEMENT_GRANT_TOKEN'),

    'rest_base_url' => env('ECONOMIC_REST_BASE_URL', 'https://restapi.e-conomic.com'),

    'openapi_base_url' => env('ECONOMIC_OPENAPI_BASE_URL'),

    'timeout' => (int) env('ECONOMIC_TIMEOUT', 15),

    'connect_timeout' => (int) env('ECONOMIC_CONNECT_TIMEOUT', 5),

    'retries' => (int) env('ECONOMIC_RETRIES', 3),

    'queue' => 'economic',

];
