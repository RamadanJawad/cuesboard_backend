<?php

return [
    'enabled' => env('API_LOG_ENABLED', true),
    'level' => env('API_LOG_LEVEL', 'info'),
    'retention_days' => max(1, (int) env('API_LOG_RETENTION_DAYS', 14)),
    'max_body_bytes' => max(256, (int) env('API_LOG_MAX_BODY_BYTES', 4096)),
    'bodies' => env('API_LOG_BODIES', in_array(env('APP_ENV', 'production'), ['local', 'testing'], true)),
    'sensitive_body_paths' => [
        'api/auth/*',
        'api/profile/password',
        'api/profile/email*',
        'api/registrations/*/payment-proof*',
        'api/organizer/matches/*/scoring-access*',
    ],
    'exclude_paths' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('API_LOG_EXCLUDE_PATHS', '')),
    ))),
];
