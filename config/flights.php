<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Flight search display cache (booke.ly BFF)
    |--------------------------------------------------------------------------
    | Contract: docs/flight-search-cache.md (mirrored from mobile).
    | Uses Laravel Cache (array/database/redis). Prefer redis in production.
    */

    'enabled' => (bool) env('FLIGHT_SEARCH_CACHE_ENABLED', true),

    /** null = default CACHE_STORE */
    'cache_store' => env('FLIGHT_SEARCH_CACHE_STORE'),

    'cache_key_prefix' => env('FLIGHT_SEARCH_CACHE_KEY_PREFIX', 'flight_search_cache:v1'),

    /** Display TTL — 1 hour */
    'ttl_seconds' => (int) env('FLIGHT_SEARCH_CACHE_TTL_SECONDS', 3600),

    /** Age under this → cache.status = fresh */
    'fresh_seconds' => (int) env('FLIGHT_SEARCH_CACHE_FRESH_SECONDS', 900),

    /** Age over this → SWR background refresh when serving stale hits */
    'swr_seconds' => (int) env('FLIGHT_SEARCH_CACHE_SWR_SECONDS', 900),

    'swr_enabled' => (bool) env('FLIGHT_SEARCH_CACHE_SWR_ENABLED', true),

    /** Hint returned by ensure-session for client OfferFreshness calibration */
    'session_expires_hint_seconds' => (int) env('FLIGHT_SESSION_EXPIRES_HINT_SECONDS', 720),

    /** Max time waiting on agency when filling a miss (seconds) */
    'agency_fill_timeout_seconds' => (int) env('FLIGHT_SEARCH_AGENCY_FILL_TIMEOUT', 45),

    /** Per-provider result poll attempts while status is pending */
    'agency_result_polls' => (int) env('FLIGHT_SEARCH_AGENCY_RESULT_POLLS', 3),

    'agency_result_poll_sleep_ms' => (int) env('FLIGHT_SEARCH_AGENCY_RESULT_POLL_SLEEP_MS', 400),

    'lock_seconds' => (int) env('FLIGHT_SEARCH_CACHE_LOCK_SECONDS', 30),

    'lock_wait_seconds' => (int) env('FLIGHT_SEARCH_CACHE_LOCK_WAIT_SECONDS', 25),

    'booking' => [
        'message' => 'Call POST /flights/ensure-session before select/price',
    ],
];
