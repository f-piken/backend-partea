<?php

return [
    'server_key' => env('MIDTRANS_SERVER_KEY'),
    // Kunci khusus untuk memeriksa signature_key pada notifikasi (berbeda dari Server Key).
    'signature_key' => env('MIDTRANS_SIGNATURE_KEY'),
    'production' => (bool) env('MIDTRANS_PRODUCTION', false),

    // Masa berlaku tagihan (menit).
    'expiry_minutes' => (int) env('MIDTRANS_EXPIRY_MINUTES', 15),
];
