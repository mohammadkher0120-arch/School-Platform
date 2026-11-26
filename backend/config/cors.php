<?php

declare(strict_types=1);

/*
 * Cross-origin access for a single-page frontend served from another origin than the API.
 *
 * The API authenticates with the session cookie, so credentials must be allowed and an origin must be named:
 * a wildcard is never valid with credentials. Leave CORS_ALLOWED_ORIGINS empty when the frontend is served from
 * the same origin as the API. List the exact origins otherwise, comma separated, for example
 * "https://app.institute.example,http://localhost:5173".
 */
return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Content-Type', 'X-Requested-With', 'X-XSRF-TOKEN'],

    // Readable by the frontend: the download name of an export and the wait time of a throttled request.
    'exposed_headers' => ['Content-Disposition', 'Retry-After'],

    'max_age' => 600,

    'supports_credentials' => true,
];
