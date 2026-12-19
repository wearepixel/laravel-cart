<?php

declare(strict_types=1);

use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Drivers\DatabaseDriver;
use Wearepixel\Cart\Drivers\MultiDriver;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Models\StoredCart;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

const SHIRT = ['cart' => ['items' => [1 => ['id' => 1, 'name' => 'Shirt']]]];
const HAT = ['cart' => ['items' => [2 => ['id' => 2, 'name' => 'Hat']]], 'wishlist' => ['items' => [3 => ['id' => 3]]]];

dataset('drivers', [
    'session' => [fn () => new SessionDriver(new SessionMock)],
    'null' => [fn () => new NullDriver],
    'database' => [fn () => new DatabaseDriver],
    'multi' => [fn () => new MultiDriver([new NullDriver, new DatabaseDriver])],
]);

test('a key with nothing stored gives an empty array', function (CartDriver $driver) {
    expect($driver->get('nobody'))->toBe([]);
})->with('drivers');

test('what is put under a key is read back, and replaced by the next put', function (CartDriver $driver) {
    $driver->put('alice', SHIRT);
    expect($driver->get('alice'))->toBe(SHIRT);

    $driver->put('alice', HAT);
    expect($driver->get('alice'))->toBe(HAT);
})->with('drivers');

test('keys do not see each other', function (CartDriver $driver) {
    $driver->put('alice', SHIRT);
    $driver->put('bob', HAT);

    expect($driver->get('alice'))->toBe(SHIRT)
        ->and($driver->get('bob'))->toBe(HAT);
})->with('drivers');

test('forgetting a key leaves the others', function (CartDriver $driver) {
    $driver->put('alice', SHIRT);
    $driver->put('bob', HAT);

    $driver->forget('alice');

    expect($driver->get('alice'))->toBe([])
        ->and($driver->get('bob'))->toBe(HAT);
})->with('drivers');

test('the database driver keeps one row for each key', function () {
    $driver = new DatabaseDriver;

    $driver->put('alice', SHIRT);
    $driver->put('alice', HAT);
    $driver->put('bob', SHIRT);

    expect(StoredCart::count())->toBe(2)
        ->and((new DatabaseDriver)->get('alice'))->toBe(HAT);

    $driver->forget('alice');

    expect(StoredCart::pluck('key')->all())->toBe(['bob']);

    $driver->put('alice', SHIRT);

    expect((new DatabaseDriver)->get('alice'))->toBe(SHIRT);
});

test('the multi driver writes to every driver and reads from the first that has the cart', function () {
    $first = new NullDriver;
    $second = new NullDriver;
    $driver = new MultiDriver([$first, $second]);

    $driver->put('alice', SHIRT);

    expect($first->get('alice'))->toBe(SHIRT)
        ->and($second->get('alice'))->toBe(SHIRT);

    $second->put('alice', HAT);

    expect($driver->get('alice'))->toBe(SHIRT);

    $first->forget('alice');

    expect($driver->get('alice'))->toBe(HAT);

    $driver->forget('alice');

    expect($first->get('alice'))->toBe([])
        ->and($second->get('alice'))->toBe([]);
});

test('the multi driver needs at least one driver', function () {
    expect(fn () => new MultiDriver([]))->toThrow(InvalidArgumentException::class);
});

test('a first write that loses a race for the key still stores the cart', function () {
    $driver = new DatabaseDriver;
    $driver->get('alice');

    (new DatabaseDriver)->put('alice', SHIRT);

    $driver->put('alice', HAT);

    expect(StoredCart::count())->toBe(1)
        ->and((new DatabaseDriver)->get('alice'))->toBe(HAT);
});
