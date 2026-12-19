<?php

declare(strict_types=1);

use Illuminate\Events\Dispatcher;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Events\ItemAdding;

beforeEach(function () {
    $this->driver = new NullDriver;
    $this->cart = new Cart($this->driver, new Dispatcher, 'alice');
});

test('a named cart has its own items and conditions', function () {
    $this->cart->add(1, 'Shirt', 3000, 1);
    $this->cart->condition(Condition::percentage('GST', 10));

    $wishlist = $this->cart->instance('wishlist');
    $wishlist->add(2, 'Hat', 1500, 1);

    expect($wishlist->instanceName())->toBe('wishlist')
        ->and($wishlist->items()->keys()->all())->toBe([2])
        ->and($wishlist->conditions())->toBeEmpty()
        ->and($wishlist->total())->toBe(1500)
        ->and($this->cart->items()->keys()->all())->toBe([1])
        ->and($this->cart->total())->toBe(3300)
        ->and($this->cart->instances())->toBe(['cart', 'wishlist']);
});

test('clearing one named cart leaves the others', function () {
    $this->cart->add(1, 'Shirt', 3000, 1);
    $this->cart->instance('wishlist')->add(2, 'Hat', 1500, 1);

    $this->cart->clear();

    expect($this->cart->isEmpty())->toBeTrue()
        ->and($this->cart->instance('wishlist')->has(2))->toBeTrue()
        ->and($this->cart->instances())->toBe(['wishlist']);
});

test('a cart needs a name', function () {
    expect(fn () => $this->cart->instance(''))->toThrow(InvalidArgumentException::class);
});

test('a cart under another key is a different cart', function () {
    $this->cart->add(1, 'Shirt', 3000, 1);

    $bob = $this->cart->forKey('bob');
    $bob->add(2, 'Hat', 1500, 1);

    expect($bob->key())->toBe('bob')
        ->and($bob->items()->keys()->all())->toBe([2])
        ->and($this->cart->key())->toBe('alice')
        ->and($this->cart->items()->keys()->all())->toBe([1]);
});

test('a key given as a closure is asked each time', function () {
    $who = 'alice';
    $cart = new Cart($this->driver, new Dispatcher, function () use (&$who) {
        return $who;
    });

    $cart->add(1, 'Shirt', 3000, 1);
    $who = 'bob';

    expect($cart->isEmpty())->toBeTrue()
        ->and($cart->instance('wishlist')->key())->toBe('bob');

    $who = 'alice';

    expect($cart->has(1))->toBeTrue();
});

test('an emptied cart leaves nothing in storage', function () {
    $this->cart->add(1, 'Shirt', 3000, 1);
    $this->cart->condition(Condition::percentage('GST', 10));

    $this->cart->remove(1);
    expect($this->driver->get('alice'))->toBe(['cart' => ['conditions' => ['GST' => Condition::percentage('GST', 10)->order(1)->toArray()]]]);

    $this->cart->clearConditions();
    expect($this->driver->get('alice'))->toBe([]);
});

test('merging adds quantities, takes the other cart\'s details and keeps both carts\' conditions', function () {
    $this->cart->add(1, 'Shirt', 3000, 1);
    $this->cart->add(2, 'Hat', 1500, 1);
    $this->cart->condition(Condition::percentage('GST', 10));

    $guest = $this->cart->forKey('guest');
    $guest->add(1, 'Shirt (new price)', 2500, 2, ['size' => 'L']);
    $guest->add(3, 'Socks', 500, 4);
    $guest->condition(Condition::fixed('Shipping', 1000)->onTotal());

    $this->cart->merge($guest);

    expect($this->cart->items()->keys()->all())->toBe([1, 2, 3])
        ->and($this->cart->get(1)->quantity)->toBe(3)
        ->and($this->cart->get(1)->price)->toBe(2500)
        ->and($this->cart->get(1)->attributes->size)->toBe('L')
        ->and($this->cart->get(3)->quantity)->toBe(4)
        ->and($this->cart->conditions()->keys()->all())->toBe(['GST', 'Shipping'])
        ->and($guest->get(1)->quantity)->toBe(2);
});

test('merging a cart into itself changes nothing', function () {
    $this->cart->add(1, 'Shirt', 3000, 2);

    $this->cart->merge($this->cart->forKey('alice'));

    expect($this->cart->get(1)->quantity)->toBe(2);
});

test('a cart can have a number for a name', function () {
    $this->cart->instance('2024')->add(1, 'Shirt', 3000, 1);

    expect($this->cart->instances())->toBe(['2024'])
        ->and($this->cart->instance($this->cart->instances()[0])->has(1))->toBeTrue();
});

test('stored data that is not a cart does not stop the cart working', function () {
    $this->driver->put('alice', ['junk' => 'not a cart', 'cart' => ['items' => 'not items'], 'wishlist' => ['items' => [2 => ['id' => 2, 'name' => 'Hat', 'price' => 1500, 'quantity' => 1]]]]);

    expect($this->cart->isEmpty())->toBeTrue();

    $this->cart->add(1, 'Shirt', 3000, 1);

    expect($this->cart->has(1))->toBeTrue()
        ->and($this->cart->instance('wishlist')->has(2))->toBeTrue()
        ->and($this->cart->instances())->toBe(['cart', 'wishlist']);
});

test('absorbing moves items and conditions and leaves behind what a listener stops', function () {
    $events = new Dispatcher;
    $events->listen(ItemAdding::class, fn ($event) => $event->item->id !== 2);

    $user = new Cart($this->driver, $events, 'user');
    $guest = $user->forKey('guest');
    $guest->add(1, 'Shirt', 3000, 1);
    $guest->condition(Condition::percentage('GST', 10));
    $this->driver->put('guest', array_replace_recursive($this->driver->get('guest'), ['cart' => ['items' => [2 => ['id' => 2, 'name' => 'Hat', 'price' => 1500, 'quantity' => 1]]]]));

    $user->absorb($guest);

    expect($user->items()->keys()->all())->toBe([1])
        ->and($user->conditions()->keys()->all())->toBe(['GST'])
        ->and($guest->items()->keys()->all())->toBe([2])
        ->and($guest->conditions())->toBeEmpty();
});
