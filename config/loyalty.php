<?php

return [
    // Pesanan minimal (setelah diskon, tanpa ongkir) agar mendapat poin.
    'min_order' => (int) env('LOYALTY_MIN_ORDER', 20000),
    // 1 poin untuk setiap kelipatan nominal ini.
    'earn_per' => (int) env('LOYALTY_EARN_PER', 10000),
    // Penukaran: sekian poin menjadi potongan sekian rupiah (sekali per pesanan).
    'redeem_points' => (int) env('LOYALTY_REDEEM_POINTS', 10),
    'redeem_value' => (int) env('LOYALTY_REDEEM_VALUE', 10000),
];
