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

    'catalog_cache_ttl' => (int) env('ZWIGGY_CATALOG_CACHE_TTL', 120),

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
