<?php

use Illuminate\Events\Dispatcher;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Events\CartCleared;
use Wearepixel\Cart\Events\CartClearing;
use Wearepixel\Cart\Events\ItemAdded;
use Wearepixel\Cart\Events\ItemAdding;
use Wearepixel\Cart\Events\ItemRemoved;
use Wearepixel\Cart\Events\ItemRemoving;
use Wearepixel\Cart\Events\ItemUpdated;
use Wearepixel\Cart\Events\ItemUpdating;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $this->events = new Dispatcher;
    $this->cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), $this->events, 'cart');

    $this->heard = [];
    $this->listen = function (string ...$events) {
        foreach ($events as $event) {
            $this->events->listen($event, function (object $e) {
                $this->heard[] = $e;
            });
        }
    };
});

test('adding an item dispatches ItemAdding then ItemAdded with the item', function () {
    ($this->listen)(ItemAdding::class, ItemAdded::class);

    $this->cart->add(455, 'Sample Item', 10099, 2);

    expect($this->heard)->toHaveCount(2)
        ->and($this->heard[0])->toBeInstanceOf(ItemAdding::class)
        ->and($this->heard[1])->toBeInstanceOf(ItemAdded::class)
        ->and($this->heard[1]->item->id)->toBe(455)
        ->and($this->heard[1]->item->price)->toBe(10099)
        ->and($this->heard[1]->cart)->toBe($this->cart);
});

test('adding several items dispatches the events once for each', function () {
    ($this->listen)(ItemAdding::class, ItemAdded::class);

    $this->cart->add([
        ['id' => 456, 'name' => 'Sample Item 1', 'price' => 6799, 'quantity' => 4],
        ['id' => 568, 'name' => 'Sample Item 2', 'price' => 6925, 'quantity' => 4],
        ['id' => 856, 'name' => 'Sample Item 3', 'price' => 5025, 'quantity' => 4],
    ]);

    expect($this->heard)->toHaveCount(6);
});

test('a listener that returns false stops an item being added', function () {
    ($this->listen)(ItemAdded::class);
    $this->events->listen(ItemAdding::class, fn () => false);

    $this->cart->add(455, 'Sample Item', 10099, 2);

    expect($this->cart->has(455))->toBeFalse()
        ->and($this->heard)->toBeEmpty();
});

test('updating an item dispatches the item before and after', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(ItemUpdating::class, ItemUpdated::class);

    $this->cart->update(455, ['price' => 5000]);

    [$updating, $updated] = $this->heard;

    expect($updating)->toBeInstanceOf(ItemUpdating::class)
        ->and($updating->item->price)->toBe(10099)
        ->and($updating->changes)->toBe(['price' => 5000])
        ->and($updated)->toBeInstanceOf(ItemUpdated::class)
        ->and($updated->item->price)->toBe(5000)
        ->and($updated->original->price)->toBe(10099);
});

test('adding an id already in the cart dispatches the update events', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(ItemAdding::class, ItemAdded::class, ItemUpdating::class, ItemUpdated::class);

    $this->cart->add(455, 'Sample Item', 10099, 1);

    expect($this->heard)->toHaveCount(2)
        ->and($this->heard[1])->toBeInstanceOf(ItemUpdated::class)
        ->and($this->heard[1]->item->quantity)->toBe(3);
});

test('a listener that returns false stops an item being updated', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(ItemUpdated::class);
    $this->events->listen(ItemUpdating::class, fn () => false);

    expect($this->cart->update(455, ['price' => 1]))->toBeFalse()
        ->and($this->cart->get(455)->price)->toBe(10099)
        ->and($this->heard)->toBeEmpty();
});

test('removing an item dispatches ItemRemoving then ItemRemoved with the item', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(ItemRemoving::class, ItemRemoved::class);

    $this->cart->remove(455);

    expect($this->heard)->toHaveCount(2)
        ->and($this->heard[0])->toBeInstanceOf(ItemRemoving::class)
        ->and($this->heard[1])->toBeInstanceOf(ItemRemoved::class)
        ->and($this->heard[1]->item->name)->toBe('Sample Item');
});

test('a listener that returns false stops an item being removed', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(ItemRemoved::class);
    $this->events->listen(ItemRemoving::class, fn () => false);

    expect($this->cart->remove(455))->toBeFalse()
        ->and($this->cart->has(455))->toBeTrue()
        ->and($this->heard)->toBeEmpty();
});

test('removing an item that is not in the cart dispatches nothing', function () {
    ($this->listen)(ItemRemoving::class, ItemRemoved::class);

    expect($this->cart->remove(999))->toBeFalse()
        ->and($this->heard)->toBeEmpty();
});

test('clearing the cart dispatches CartClearing then CartCleared', function (string $method) {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(CartClearing::class, CartCleared::class);

    $this->cart->{$method}();

    expect($this->heard)->toHaveCount(2)
        ->and($this->heard[0])->toBeInstanceOf(CartClearing::class)
        ->and($this->heard[1])->toBeInstanceOf(CartCleared::class)
        ->and($this->cart->isEmpty())->toBeTrue();
})->with(['clear', 'clearItems']);

test('a listener that returns false stops the cart being cleared', function (string $method) {
    $this->cart->add(455, 'Sample Item', 10099, 2);
    ($this->listen)(CartCleared::class);
    $this->events->listen(CartClearing::class, fn () => false);

    expect($this->cart->{$method}())->toBeFalse()
        ->and($this->cart->has(455))->toBeTrue()
        ->and($this->heard)->toBeEmpty();
})->with(['clear', 'clearItems']);
