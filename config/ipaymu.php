<?php

return [
    'va' => env('IPAYMU_VA'),
    'api_key' => env('IPAYMU_API_KEY'),
    'production' => (bool) env('IPAYMU_PRODUCTION', false),

    // notify_url: URL publik backend. return_url: halaman customer.
    'notify_url' => env('IPAYMU_NOTIFY_URL'),
    'return_url' => env('IPAYMU_RETURN_URL'),

    // Masa berlaku tagihan (jam).
    'expiry_hours' => (int) env('IPAYMU_EXPIRY_HOURS', 1),
];
