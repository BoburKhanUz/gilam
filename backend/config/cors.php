<?php

/*
| Cross-origin browser access to the API (Phase 14, D2). Only the origins
| listed in CORS_ALLOWED_ORIGINS (comma-separated, exact origins) may call
| the API from a browser; the default is none. The mobile apps are not
| browsers and the Super Admin web calls the API from its server, so
| production needs no entry; development lists the Flutter web origin.
| Authentication is by bearer token only: credentials are never allowed.
*/

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],

    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'X-Request-Id', 'Idempotency-Key'],

    // Readable by allowed browser clients: request correlation, rate-limit
    // back-off and CSV export file names.
    'exposed_headers' => ['X-Request-Id', 'Retry-After', 'Content-Disposition', 'Idempotent-Replayed'],

    'max_age' => 600,

    'supports_credentials' => false,
];
