<?php

$localish = in_array(env('APP_ENV', 'production'), ['local', 'testing', 'development'], true);

return [
    // OFF by default everywhere. Set GIFT_PAYMENTS_ENABLED=true to expose mock gift payments.
    'payments_enabled' => filter_var(env('GIFT_PAYMENTS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    // Only the mock driver exists in this stage. Real providers are not wired.
    'driver' => env('GIFT_PAYMENT_DRIVER', 'mock'),

    'currency' => 'ILS',

    // Absolute safety cap, in agorot (₪10,000).
    'absolute_cap_agorot' => (int) env('GIFT_ABSOLUTE_CAP_AGOROT', 1000000),

    'defaults' => [
        'min_amount' => 1800,          // ₪18
        'max_amount' => 500000,        // ₪5,000
        'fee_percent' => 2.5,
        'fee_payer' => 'guest',
        'suggested_amounts' => [18000, 36000, 50000, 100000],
    ],

    'rate_limit' => [
        'per_ip_per_minute' => (int) env('GIFT_CREATE_PER_IP', 10),
        'per_event_per_minute' => (int) env('GIFT_CREATE_PER_EVENT', 30),
    ],

    'mock' => [
        'secret' => env('GIFT_MOCK_SECRET', 'local-gift-mock-secret'),
        // success | failure | amount_mismatch | bad_signature
        'outcome' => env('GIFT_MOCK_OUTCOME', 'success'),
        'page_enabled' => $localish,
    ],
];
