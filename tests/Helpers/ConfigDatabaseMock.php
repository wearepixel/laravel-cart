<?php

use Wearepixel\Cart\Tests\Helpers\MockCartModel;

return [
    'format_numbers' => true,
    'decimals' => 2,
    'round_mode' => 'up',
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
