<?php

return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => [],
    'allowed_origins_patterns' => [
        '#^http://192\.168\.1\.\d+(?::\d+)?$#',
        '#^http://localhost(?::\d+)?$#',
        '#^http://127\.0\.0\.1(?::\d+)?$#',
    ],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
