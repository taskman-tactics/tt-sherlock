<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Rollful API base URL
    |--------------------------------------------------------------------------
    |
    | Base URL for the Rollful HTTP dice API. No API key is required.
    | @see https://rollful.dev/docs/api
    |
    */

    'base_url' => env('ROLLFUL_BASE_URL', 'https://api.rollful.dev'),

    /*
    |--------------------------------------------------------------------------
    | HTTP timeout (seconds)
    |--------------------------------------------------------------------------
    */

    'timeout' => env('ROLLFUL_TIMEOUT', 10),

];
