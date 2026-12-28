<?php

return [
    'currency' => 'INR',

    // All money in the system is stored as integer paise (1 INR = 100 paise).
    'tax_percent' => (int) env('ZWIGGY_TAX_PERCENT', 5),
    'delivery_fee_paise' => (int) env('ZWIGGY_DELIVERY_FEE_PAISE', 3000),
    'free_delivery_above_paise' => (int) env('ZWIGGY_FREE_DELIVERY_ABOVE_PAISE', 50000),

    'unpaid_order_ttl_minutes' => (int) env('ZWIGGY_UNPAID_ORDER_TTL', 15),
    'require_verified_email' => (bool) env('ZWIGGY_REQUIRE_VERIFIED_EMAIL', true),

    'access_token_minutes' => (int) env('ZWIGGY_ACCESS_TOKEN_MINUTES', 15),
    'refresh_token_days' => (int) env('ZWIGGY_REFRESH_TOKEN_DAYS', 30),

    // Requests per minute. Defaults are production-sane; raise them via .env only for load tests.
    'rate_limits' => [
        'api' => (int) env('ZWIGGY_RATE_LIMIT_API', 120),
        'auth' => (int) env('ZWIGGY_RATE_LIMIT_AUTH', 10),
        'orders' => (int) env('ZWIGGY_RATE_LIMIT_ORDERS', 20),
        'webhooks' => (int) env('ZWIGGY_RATE_LIMIT_WEBHOOKS', 300),
    ],

    // Address to map point (OpenStreetMap Nominatim). Failures are silent: the record just has no pin.
    'geocoding' => [
        'enabled' => (bool) env('GEOCODER_ENABLED', true),
        'url' => env('GEOCODER_URL', 'https://nominatim.openstreetmap.org/search'),
        'country' => env('GEOCODER_COUNTRY', 'in'),
        'timeout' => (int) env('GEOCODER_TIMEOUT', 4),
        'user_agent' => env('GEOCODER_USER_AGENT', 'Zwiggy/1.0 (food ordering demo)'),
    ],

    'catalog_cache_ttl' => (int) env('ZWIGGY_CATALOG_CACHE_TTL', 120),

    // Transactional outbox: at-least-once delivery of post-commit side effects.
    'outbox' => [
        'max_attempts' => (int) env('OUTBOX_MAX_ATTEMPTS', 8),   // then the row is parked (failed_at) for a human
        'lease_seconds' => 120,                                   // how long a claimed row is invisible to other publishers
        'retention_days' => 7,                                    // delivered rows kept for audit, then pruned
    ],

    // Payment reconciliation: repair state when a provider webhook is lost or delayed.
    'reconcile' => [
        'grace_minutes' => (int) env('RECONCILE_GRACE_MINUTES', 2),         // give the normal webhook time to arrive first
        'lookback_hours' => (int) env('RECONCILE_LOOKBACK_HOURS', 48),
        'stuck_refund_minutes' => (int) env('RECONCILE_STUCK_REFUND_MINUTES', 10),
    ],

    // Prometheus scrape token for GET /api/v1/metrics. Required in production (the endpoint is hidden without it).
    'metrics' => [
        'token' => env('METRICS_TOKEN'),
        // Per-request counters cost several cache writes per request. null = automatic: on for Redis/Memcached
        // (fast, atomic) and off for file/database caches, where they would slow every request down.
        'requests' => env('ZWIGGY_REQUEST_METRICS') === null ? null : filter_var(env('ZWIGGY_REQUEST_METRICS'), FILTER_VALIDATE_BOOLEAN),
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:3000'),

    'payments' => [
        // simulated | razorpay
        'driver' => env('PAYMENT_DRIVER', 'simulated'),
        'simulated_secret' => env('SIMULATED_WEBHOOK_SECRET', 'simulated-secret'),
        'razorpay' => [
            'key_id' => env('RAZORPAY_KEY_ID'),
            'key_secret' => env('RAZORPAY_KEY_SECRET'),
            'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        ],
    ],
];
