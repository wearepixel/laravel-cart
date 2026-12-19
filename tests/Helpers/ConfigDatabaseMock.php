<?php

use Wearepixel\Cart\Tests\Helpers\MockCartModel;

return [
    'driver' => 'database',
    'storage' => [
        'session',
        'database' => [
            'model' => MockCartModel::class,
            'id' => 'session_id',
            'items' => 'items',
            'conditions' => 'conditions',
        ],
    ],
];
