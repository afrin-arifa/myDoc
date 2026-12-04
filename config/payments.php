<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Online payment driver
    |--------------------------------------------------------------------------
    |
    | "none" (default): no online payments. Staff still record payments taken at the clinic counter.
    | "sslcommerz": SSLCommerz hosted checkout (bKash, Nagad, Rocket, cards and internet banking in Bangladesh).
    |
    | Automated tests never reach a real gateway: the testing environment forces "none" unless a test swaps in
    | App\Services\Payments\FakePaymentGateway.
    |
    */
    'driver' => env('PAYMENT_DRIVER', 'none'),

    'currency' => 'BDT',

    'timeout' => (int) env('PAYMENT_TIMEOUT', 15),
    'connect_timeout' => (int) env('PAYMENT_CONNECT_TIMEOUT', 5),

    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        // true: sandbox.sslcommerz.com (test cards, no real money). Set false only with live credentials.
        'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
    ],
];
