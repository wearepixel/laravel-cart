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
