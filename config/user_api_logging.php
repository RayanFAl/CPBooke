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

    /**
     * Recursive key names (case-insensitive) replaced with [REDACTED].
     * Aligned with provider_api_logging where appropriate (PII + secrets).
     */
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
        'api_key',
        'api_secret',
        'client_secret',
        'otp',
        'pin',
        'secret',
        'two_factor_secret',
        'bearer',
        'credentials',
        'card_number',
        'cvv',
        'cvc',
        'card_cvv',
        'pan',
        'card_holder',
        'account_number',
        'iban',
        'passport',
        'passport_number',
        'passport_expiry',
        'passport_issue_date',
        'document_number',
        'national_id',
        'nationality_id',
        'date_of_birth',
        'dob',
        'birth_date',
        'first_name',
        'last_name',
        'middle_name',
        'full_name',
        'given_name',
        'family_name',
        'passenger_name',
        'email',
        'phone',
        'phone_number',
        'mobile',
        'mobile_number',
        'contact_email',
        'contact_phone',
        'iccid',
        'activation_code',
        'qr',
        'qr_code',
        'qrcode',
    ],

    /**
     * Substring fragments matched inside key names (e.g. passportNo, qrCode).
     * When empty/absent, PayloadRedactor falls back to provider_api_logging.redact_key_contains.
     */
    'redact_key_contains' => [
        'passport',
        'password',
        'authorization',
        'access_token',
        'refresh_token',
        'api_key',
        'api_secret',
        'passenger_name',
        'phone_number',
        'card_number',
        'activation_code',
        'national_id',
        'qr_code',
    ],
];
