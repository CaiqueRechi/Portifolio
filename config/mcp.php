<?php

return [
    'enabled' => env('MCP_ENABLED', false),
    'version' => '1.0.0',
    'protocol_version' => env('MCP_PROTOCOL_VERSION', '2026-07-28'),
    'write_enabled' => env('MCP_WRITE_ENABLED', false),

    'auth' => [
        'local_token_enabled' => env('MCP_LOCAL_TOKEN_ENABLED', false),
        'local_token' => env('MCP_LOCAL_TOKEN'),
        'local_user_id' => env('MCP_LOCAL_USER_ID'),
    ],

    'http' => [
        'max_body_bytes' => (int) env('MCP_MAX_BODY_BYTES', 1024 * 1024),
        'allowed_origins' => array_filter(
            array_map('trim', explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))),
        ),
    ],

    'rate_limits' => [
        'requests_per_minute' => (int) env('MCP_RATE_LIMIT_PER_MINUTE', 60),
    ],
];
