<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS)
    |--------------------------------------------------------------------------
    |
    | Only the SRP website may call the intake endpoints from a browser.
    | With SRP_WEBSITE_ORIGIN empty, no origin is allowed.
    |
    */

    'paths' => ['api/intake/*'],

    'allowed_methods' => ['POST'],

    // Scheme + domain only, e.g. https://www.example.com
    'allowed_origins' => array_filter([rtrim((string) env('SRP_WEBSITE_ORIGIN'), '/')]),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'X-Intake-Secret'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
