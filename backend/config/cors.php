<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*'],

    // PUT: a store account replaces its favourites and bag (routes/api.php)
    'allowed_methods' => ['GET', 'POST', 'PUT'],

    // config/florea.php sorts after this file, so read it directly.
    'allowed_origins' => (require __DIR__.'/florea.php')['store_origins'],

    // Never-matching pattern: forces dynamic mode so a lone origin is not echoed to every caller.
    'allowed_origins_patterns' => ['#(?!)#'],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => false,

];
