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

    /** Display TTL — 6 hours (was 1h; short TTL caused frequent cold agency runs) */
    'ttl_seconds' => (int) env('FLIGHT_SEARCH_CACHE_TTL_SECONDS', 21600),

    /** Age under this → cache.status = fresh */
    'fresh_seconds' => (int) env('FLIGHT_SEARCH_CACHE_FRESH_SECONDS', 3600),

    /** Age over this → SWR background refresh when serving stale hits */
    'swr_seconds' => (int) env('FLIGHT_SEARCH_CACHE_SWR_SECONDS', 3600),

    'swr_enabled' => (bool) env('FLIGHT_SEARCH_CACHE_SWR_ENABLED', true),

    /**
     * Cold miss must not block the mobile request on agency collect (~45–55s).
     * When true: return 202 (empty + refreshing) and fill via async queue.
     * Set false only for emergency sync fill / older test harnesses.
     */
    'async_miss_enabled' => (bool) env('FLIGHT_SEARCH_CACHE_ASYNC_MISS', true),

    /**
     * Queue connection for cold-miss fill jobs. Leave null to use QUEUE_CONNECTION,
     * but never fall back to `sync` (that re-blocks the HTTP request).
     */
    'fill_queue_connection' => env('FLIGHT_SEARCH_CACHE_FILL_QUEUE'),

    /** Hint for clients that poll after a 202 miss (mobile v1 just falls to agency). */
    'async_miss_poll_after_ms' => (int) env('FLIGHT_SEARCH_CACHE_ASYNC_MISS_POLL_MS', 1500),

    /** Hint returned by ensure-session for client OfferFreshness calibration */
    'session_expires_hint_seconds' => (int) env('FLIGHT_SESSION_EXPIRES_HINT_SECONDS', 720),

    /** Max time waiting on agency when filling a miss (seconds) — background job only */
    'agency_fill_timeout_seconds' => (int) env('FLIGHT_SEARCH_AGENCY_FILL_TIMEOUT', 45),

    /** Per-provider result poll attempts while status is pending */
    'agency_result_polls' => (int) env('FLIGHT_SEARCH_AGENCY_RESULT_POLLS', 3),

    'agency_result_poll_sleep_ms' => (int) env('FLIGHT_SEARCH_AGENCY_RESULT_POLL_SLEEP_MS', 400),

    'lock_seconds' => (int) env('FLIGHT_SEARCH_CACHE_LOCK_SECONDS', 30),

    'lock_wait_seconds' => (int) env('FLIGHT_SEARCH_CACHE_LOCK_WAIT_SECONDS', 25),

    'booking' => [
        'message' => 'Call POST /flights/ensure-session before select/price',
    ],

    /*
    |--------------------------------------------------------------------------
    | Flight calendar fare hints (separate from search-cache)
    |--------------------------------------------------------------------------
    | Contract: docs/flight-calendar-hints.md
    | Updated as a side-effect of every successful search-cache write.
    */

    'calendar_hints' => [
        'enabled' => (bool) env('FLIGHT_CALENDAR_HINTS_ENABLED', true),

        /** null = same store as search cache / default CACHE_STORE */
        'cache_store' => env('FLIGHT_CALENDAR_HINTS_STORE'),

        'cache_key_prefix' => env('FLIGHT_CALENDAR_HINTS_KEY_PREFIX', 'flight_calendar_hints:v1'),

        /** Hint lifetime — 14 days */
        'ttl_seconds' => (int) env('FLIGHT_CALENDAR_HINTS_TTL_SECONDS', 1_209_600),

        /** After this age, a newer (even higher) price may overwrite */
        'stale_seconds' => (int) env('FLIGHT_CALENDAR_HINTS_STALE_SECONDS', 86_400),

        /**
         * Defaults when GET omits pax/cabin (mobile DualMonthCalendar v1).
         * Must match the key used when searches typically write hints.
         */
        'default_cabin_class' => env('FLIGHT_CALENDAR_HINTS_DEFAULT_CABIN', 'economy'),
        'default_adults' => (int) env('FLIGHT_CALENDAR_HINTS_DEFAULT_ADULTS', 1),
        'default_children' => (int) env('FLIGHT_CALENDAR_HINTS_DEFAULT_CHILDREN', 0),
        'default_infants' => (int) env('FLIGHT_CALENDAR_HINTS_DEFAULT_INFANTS', 0),

        /** Daily warm job — off by default; enable intentionally */
        'warm_enabled' => (bool) env('FLIGHT_CALENDAR_HINTS_WARM_ENABLED', false),

        /** JSON list of {origin,destination,cabin_class?} or "MJI|TUN" strings */
        'warm_routes' => env('FLIGHT_CALENDAR_HINTS_WARM_ROUTES', '["MJI|TUN","MJI|IST","BEN|TUN"]'),

        'warm_days' => (int) env('FLIGHT_CALENDAR_HINTS_WARM_DAYS', 30),

        'warm_delay_seconds' => (int) env('FLIGHT_CALENDAR_HINTS_WARM_DELAY_SECONDS', 15),

        'warm_timezone' => env('FLIGHT_CALENDAR_HINTS_WARM_TIMEZONE', 'Africa/Tripoli'),
    ],
];
