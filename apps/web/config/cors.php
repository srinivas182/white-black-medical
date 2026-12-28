<?php

declare(strict_types=1);

return [
    // Phone apps do not need this. It is only for the browser preview of the apps on a test system.
    'paths' => ['api/*'],
    'allowed_methods' => ['GET', 'POST', 'PUT', 'DELETE'],
    'allowed_origins' => array_filter(explode(',', (string) env('CORS_ORIGINS', ''))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-App'],
    'exposed_headers' => ['X-Country'],
    'max_age' => 600,
    'supports_credentials' => false,
];
