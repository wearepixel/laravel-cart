<?php

use Wearepixel\Cart\Models\StoredCart;

return [
    /*
     * ---------------------------------------------------------------
     * Storage
     * ---------------------------------------------------------------
     * Supported: "session", "database", "redis", "null", "multi"
     */
    'driver' => 'session',

    /*
     * ---------------------------------------------------------------
     * Carts for logged-in users
     * ---------------------------------------------------------------
     * When true, a logged-in user's cart is stored under their user id,
     * not their session, so it follows them between devices. What they
     * added before logging in is merged into it at login. Use the
     * database or redis driver: a session does not outlive a logout.
     *
     * The guard is the one whose users own carts. Null uses the default.
     */
    'user_carts' => env('CART_USER_CARTS', false),

    'guard' => null,

    /*
     * ---------------------------------------------------------------
     * Pruning
     * ---------------------------------------------------------------
     * cart:prune deletes database carts not changed for this many days.
     */
    'prune_after_days' => 30,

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
        'database' => [
            'model' => StoredCart::class,
        ],

        'redis' => [
            'connection' => 'default',
            'ttl' => 604800, // 7 days in seconds
        ],

        'multi' => ['session', 'database'],
    ],
];
