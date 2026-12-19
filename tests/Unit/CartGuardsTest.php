<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\SessionDriver;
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

    expect(fn () => $this->cart->update(1, ['quantity' => ['relative' => false, 'value' => $quantity]]))
        ->toThrow(InvalidItemException::class, 'The quantity must be at least 0.1.');

    expect($this->cart->get(1)->quantity)->toBe(2);
    expect($this->cart->total())->toBe(200);
})->with([-5, 0, 0.05]);

test('a whole quantity stays an integer', function () {
    $this->cart->add(1, 'Sample Item', 100, '2');

    expect($this->cart->get(1)->quantity)->toBe(2);

    $this->cart->update(1, ['quantity' => 1]);
    expect($this->cart->get(1)->quantity)->toBe(3);

    $this->cart->update(1, ['quantity' => ['relative' => false, 'value' => 5]]);
    expect($this->cart->get(1)->quantity)->toBe(5);

    $this->cart->update(1, ['quantity' => 0.5]);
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
