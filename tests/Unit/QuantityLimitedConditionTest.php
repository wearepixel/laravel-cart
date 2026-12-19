<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $this->cart = new Cart(
        new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'),
        $events,
        'cart'
    );
});

afterEach(function () {
    Mockery::close();
});

describe('quantity-limited item conditions', function () {
    test('condition without applies_to applies to all items', function () {
        $discount = Condition::percentage('5% Off', -5)->type('discount');

        $this->cart->add([
            'id' => 1,
            'name' => 'Widget',
            'price' => 5000,
            'quantity' => 2,
            'attributes' => [],
            'conditions' => $discount,
        ]);

        // Without applies_to: 50*0.95 * 2 = 95
        expect($this->cart->get(1)->total())->toEqual(9500);
        expect($this->cart->subtotal())->toEqual(9500);
    });

    test('condition with applies_to only discounts that many items', function () {
        $discount = Condition::percentage('5% Off First Item', -5)->type('discount')->forFirst(1);

        $this->cart->add([
            'id' => 1,
            'name' => 'Widget',
            'price' => 5000,
            'quantity' => 2,
            'attributes' => [],
            'conditions' => $discount,
        ]);

        // applies_to: 1 → (50*0.95) + 50 = 97.5
        expect($this->cart->get(1)->total())->toEqual(9750);
        expect($this->cart->subtotal())->toEqual(9750);
    });

    test('applies_to greater than or equal to quantity discounts all items', function () {
        $discount = Condition::percentage('5% Off', -5)->type('discount')->forFirst(5);

        $this->cart->add([
            'id' => 1,
            'name' => 'Widget',
            'price' => 5000,
            'quantity' => 2,
            'attributes' => [],
            'conditions' => $discount,
        ]);

        // applies_to 5 >= qty 2, so all items discounted: 50*0.95 * 2 = 95
        expect($this->cart->get(1)->total())->toEqual(9500);
    });

    test('applies_to of zero means condition does not apply to any item', function () {
        $discount = Condition::percentage('5% Off', -5)->type('discount')->forFirst(0);

        $this->cart->add([
            'id' => 1,
            'name' => 'Widget',
            'price' => 5000,
            'quantity' => 2,
            'attributes' => [],
            'conditions' => $discount,
        ]);

        // applies_to 0: no items discounted → 50 * 2 = 100
        expect($this->cart->get(1)->total())->toEqual(10000);
    });

    test('multiple conditions where only one has applies_to', function () {
        $limitedDiscount = Condition::percentage('10% Off First Item', -10)->type('discount')->forFirst(1);

        $globalDiscount = Condition::percentage('5% Off All', -5)->type('discount');

        $this->cart->add([
            'id' => 1,
            'name' => 'Widget',
            'price' => 10000,
            'quantity' => 2,
            'attributes' => [],
            'conditions' => [$limitedDiscount, $globalDiscount],
        ]);

        // Item 1: 100 * 0.90 * 0.95 = 85.50
        // Item 2: 100 * 0.95 = 95.00 (only global applies)
        // Total: 180.50
        expect($this->cart->get(1)->total())->toEqual(18050);
    });

    test('getAppliesToQuantity returns null when not set', function () {
        $condition = Condition::percentage('Discount', -5)->type('discount');

        expect($condition->appliesTo)->toBeNull();
    });

    test('getAppliesToQuantity returns the set value', function () {
        $condition = Condition::percentage('Discount', -5)->type('discount')->forFirst(3);

        expect($condition->appliesTo)->toBe(3);
    });
});
