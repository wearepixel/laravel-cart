<?php

return [
    /*
     * ---------------------------------------------------------------
     * Storage
     * ---------------------------------------------------------------
     * Supported: "session", "database", "redis", "null", "multi"
     */
    'driver' => 'session',

    'storage' => [
        'database' => [
            'model' => '',
            'id' => '',
            'items' => '',
            'conditions' => '',
        ],
    ],

    /*
     * ---------------------------------------------------------------
     * Display
     * ---------------------------------------------------------------
     * Amounts are integers in minor units, such as cents. Cart::format()
     * turns one into a string in this currency (an ISO 4217 code) and
     * locale. A null locale uses the application's locale.
     */
    'currency' => env('CART_CURRENCY', 'USD'),

    'locale' => env('CART_LOCALE'),

    /*
     * ---------------------------------------------------------------
     * Driver-specific options
     * ---------------------------------------------------------------
     */
    'drivers' => [
        'redis' => [
            'connection' => 'default',
            'ttl' => 604800, // 7 days in seconds
        ],

        'multi' => ['session', 'database'],
    ],
];
