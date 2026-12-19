<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\AmountTooLargeException;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Exceptions\InvalidItemException;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $this->cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), $events, 'shopping');
});

test('a quantity cannot be set below the minimum', function (int|float $quantity) {
    $this->cart->add(1, 'Sample Item', 100, 2);

    expect(fn () => $this->cart->updateQuantity(1, $quantity))
        ->toThrow(InvalidItemException::class, 'The quantity must be at least 0.1.');

    expect($this->cart->get(1)->quantity)->toBe(2);
    expect($this->cart->total())->toBe(200);
})->with([-5, 0.05]);

test('a whole quantity stays an integer', function () {
    $this->cart->add(1, 'Sample Item', 100, '2');

    expect($this->cart->get(1)->quantity)->toBe(2);

    $this->cart->increment(1);
    expect($this->cart->get(1)->quantity)->toBe(3);

    $this->cart->updateQuantity(1, 5);
    expect($this->cart->get(1)->quantity)->toBe(5);

    $this->cart->increment(1, 0.5);
    expect($this->cart->get(1)->quantity)->toBe(5.5);

    expect($this->cart->quantity())->toBe(5.5);
    expect($this->cart->total())->toBe(550);
});

test('an item cannot be updated with a condition that is not a Condition', function () {
    $this->cart->add(1, 'Sample Item', 1000, 1);

    expect(fn () => $this->cart->update(1, ['conditions' => [['name' => 'Sale', 'type' => 'sale', 'value' => '-10.5']]]))
        ->toThrow(InvalidConditionException::class);

    expect($this->cart->total())->toBe(1000);
});

test('a price or fixed amount too large to calculate with is rejected', function () {
    expect(fn () => $this->cart->add(1, 'Sample Item', PHP_INT_MAX, 2))->toThrow(InvalidItemException::class);

    expect(fn () => Condition::fromArray(['name' => 'Fee', 'value' => '99999999999999999999']))
        ->toThrow(InvalidConditionException::class);

    expect(fn () => Condition::percentage('Fee', 99999999999999999999)->type('fee'))
        ->toThrow(InvalidConditionException::class);
});

test('a condition limited to some units is applied to the part of a unit left over', function () {
    $this->cart->add(1, 'Sample Item', 1000, 2.5, [], Condition::percentage('First one', -10)
        ->type('sale')
        ->forFirst(1));

    expect($this->cart->get(1)->total())->toBe(900 + 1000 + 500);

    $this->cart->add(2, 'Half Item', 1000, 0.5, [], Condition::percentage('First one', -10)->type('sale')->forFirst(1));

    expect($this->cart->get(2)->total())->toBe(450);
});

test('the active conditions are the ones the totals used', function () {
    $this->cart->add(1, 'Sample Item', 10000, 1);

    $this->cart->condition(Condition::percentage('Half off', -50)->type('promo')->minimum(6000));
    $this->cart->condition(Condition::fixed('Big order fee', 500)->type('fee')->onTotal()->minimum(6000));

    expect($this->cart->subtotal())->toBe(5000);
    expect($this->cart->total())->toBe(5000);
    expect($this->cart->activeConditions()->keys()->all())->toBe(['Half off']);
});

test('an item whose price times quantity is too large is rejected', function () {
    expect(fn () => $this->cart->add(1, 'Sample Item', 999_999_999_999_999, 2))
        ->toThrow(InvalidItemException::class, 'The price times the quantity is too large.');

    $this->cart->add(1, 'Sample Item', 1000, 1);

    expect(fn () => $this->cart->updateQuantity(1, PHP_INT_MAX))->toThrow(InvalidItemException::class);

    expect($this->cart->total())->toBe(1000);
});

test('a total too large to hold exactly throws instead of returning a wrong amount', function () {
    $this->cart->add(1, 'Sample Item', 999_999_999_999_999, 1);

    foreach (['First', 'Second'] as $name) {
        $this->cart->condition(Condition::percentage($name, 9999));
    }

    expect(fn () => $this->cart->total())->toThrow(AmountTooLargeException::class);
});

test('a condition limited to some units is priced without counting every unit', function () {
    $this->cart->add(1, 'Sample Item', 100, 20_000_000, [], [
        Condition::percentage('First three', -10)->forFirst(3),
        Condition::fixed('First ten million', -1)->forFirst(10_000_000),
    ]);

    $started = hrtime(true);
    $total = $this->cart->get(1)->total();
    $milliseconds = (hrtime(true) - $started) / 1e6;

    expect($total)->toBe(3 * 89 + 9_999_997 * 99 + 10_000_000 * 100)
        ->and($milliseconds)->toBeLessThan(500);
});

test('conditions limited to different numbers of units each apply to their own units', function () {
    $this->cart->add(1, 'Sample Item', 1000, 4.5, [], [
        Condition::fixed('First', -100)->forFirst(1),
        Condition::fixed('First three', -50)->forFirst(3),
        Condition::fixed('None', -999)->forFirst(0),
    ]);

    expect($this->cart->get(1)->total())->toBe(850 + 950 + 950 + 1000 + 500);
});
