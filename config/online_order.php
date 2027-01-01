<?php

return [
    // Jam menerima pesanan dari halaman customer (format 24 jam, HH:MM).
    'open' => env('ONLINE_ORDER_OPEN', '09:00'),
    'close' => env('ONLINE_ORDER_CLOSE', '23:00'),
    'timezone' => env('ONLINE_ORDER_TIMEZONE', 'Asia/Jakarta'),
];
