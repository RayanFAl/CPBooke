<?php

return [
    /**
     * Max characters stored/returned for request/response/context JSON after redaction.
     * Truncation keeps a valid JSON structure with a preview marker.
     */
    'max_body_chars' => (int) env('PROVIDER_API_LOGGING_MAX_BODY_CHARS', 50000),

    /**
     * Metadata-only outbound flight search/results logging via ProviderApiHttpClient.
     * Never stores request/response bodies for these operations.
     */
    'flight_meta_logging_enabled' => (bool) env('PROVIDER_API_FLIGHT_META_LOGGING', true),

    /**
     * Results polls are high-volume. Modes:
     * - failures_and_first_success (default): log every failure + first success per search_uuid+provider_id
     * - failures_only: log only non-success responses
     * Invalid values fall back to failures_and_first_success at runtime (with a warning).
     */
    'flight_results_log_mode' => env('PROVIDER_API_FLIGHT_RESULTS_LOG_MODE', 'failures_and_first_success'),

    /**
     * Cache TTL for successful results-log dedupe keys (minutes).
     * Clamped at runtime to 1–60. Default 10 preserves prior hardcoded behavior.
     */
    'flight_results_dedupe_ttl_minutes' => (int) env('PROVIDER_API_FLIGHT_RESULTS_DEDUPE_TTL_MINUTES', 10),

    /**
     * Recursive key names (case-insensitive) replaced with [REDACTED].
     * Applied on write (ProviderApiLogService) and again on admin read.
     */
    'redact_keys' => [
        // Secrets / auth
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
        'secret',
        'two_factor_secret',
        'otp',
        'pin',
        'bearer',
        'credentials',
        // Payment
        'card_number',
        'cvv',
        'cvc',
        'card_cvv',
        'pan',
        'card_holder',
        'account_number',
        'iban',
        // Identity / passenger PII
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
        // Contact
        'email',
        'phone',
        'phone_number',
        'mobile',
        'mobile_number',
        'contact_email',
        'contact_phone',
        // eSIM secrets
        'iccid',
        'activation_code',
        'qr',
        'qr_code',
        'qrcode',
    ],

    /**
     * Longer fragments matched as substrings inside key names (e.g. passportNo, qrCode).
     * Keep this list conservative to avoid over-redaction.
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

    /** Query/fragment parameter names stripped from URLs. */
    'url_redact_params' => [
        'token',
        'access_token',
        'refresh_token',
        'api_key',
        'apikey',
        'api_secret',
        'password',
        'secret',
        'authorization',
        'key',
        'signature',
    ],
];
