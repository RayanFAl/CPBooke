<?php

return [
    'enabled' => (bool) env('USER_API_LOGGING_ENABLED', true),

    'retention_days' => (int) env('USER_API_LOGGING_RETENTION_DAYS', 30),

    /** Max characters stored for request/response body JSON. */
    'max_body_chars' => (int) env('USER_API_LOGGING_MAX_BODY_CHARS', 50000),

    /** Skip these path prefixes (no leading slash required). */
    'exclude_paths' => [
        'up',
        'api/v1/app/health',
    ],

    /** Recursive key names (case-insensitive) replaced with [REDACTED]. */
    'redact_keys' => [
        'password',
        'password_confirmation',
        'current_password',
        'old_password',
        'new_password',
        'token',
        'access_token',
        'refresh_token',
        'plain_text_token',
        'authorization',
        'otp',
        'pin',
        'secret',
        'two_factor_secret',
        'card_number',
        'cvv',
        'cvc',
        'card_cvv',
        'pan',
    ],
];
