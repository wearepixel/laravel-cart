<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\DatabaseDriver;
use Wearepixel\Cart\Tests\Helpers\MockCartModel;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $this->cart = new Cart(
        new DatabaseDriver(
            MockCartModel::class,
            'session_id',
            'items',
            'conditions',
            'SAMPLESESSIONKEY',
        ),
        $events,
        'cart',
        require (__DIR__.'/../Helpers/ConfigDatabaseMock.php')
    );
});

afterEach(function () {
    Mockery::close();
});

describe('database cart', function () {
    test('can add an item', function () {
        $this->cart->add(1, 'Sample Item', 10099, 2, []);

        expect($this->cart->isEmpty())->toBeFalse('Cart should not be empty');
        expect($this->cart->items()->count())->toEqual(1, 'Cart content should be 1');
        expect($this->cart->items()->first()->id)->toEqual(1, 'Item added has ID of 1 so first content ID should be 1');
        expect($this->cart->items()->first()->price)->toEqual(10099, 'Item added has price of 100.99 so first content price should be 100.99');

        expect(MockCartModel::all()->count())->toEqual(1, 'The carts database table should have 1 row');
    });

    test('can add and remove an item', function () {
        $this->cart->add(1, 'Sample Item', 10099, 2, []);

        expect($this->cart->isEmpty())->toBeFalse('Cart should not be empty');
        expect($this->cart->items()->count())->toEqual(1, 'Cart content should be 1');
        expect($this->cart->items()->first()->id)->toEqual(1, 'Item added has ID of 1 so first content ID should be 1');
        expect($this->cart->items()->first()->price)->toEqual(10099, 'Item added has price of 100.99 so first content price should be 100.99');

        expect(MockCartModel::all()->count())->toEqual(1, 'The carts database table should have 1 row');

        $this->cart->remove(1);

        $cartModel = MockCartModel::first();

        expect($this->cart->isEmpty())->toBeTrue('Cart should be empty');
        expect($this->cart->items()->count())->toEqual(0, 'Cart content should be 0');
        expect($cartModel->items)->toEqual([], 'The carts database table should have 0 row');
    });

    test('can add an item with an item level condition', function () {
        $saleCondition = Condition::percentage('5% Discount', -5)->type('sale');

        $item = [
            'id' => 1,
            'name' => 'Chicken Curry',
            'price' => 1895,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => $saleCondition,
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->subtotal())->toEqual(1895);
        expect($this->cart->get(1)->total())->toEqual(1800);
        expect($this->cart->subtotal())->toEqual(1800, 'Cart should have subtotal of 18');
        expect($this->cart->total())->toEqual(1800, 'Cart should have total of 18');
    });

    test('can add an item with multiple item level conditions', function () {
        $saleCondition = Condition::percentage('5% Discount', -5)->type('sale');

        $gstCondition = Condition::percentage('GST', 2.5)->type('gst');

        $item = [
            'id' => 1,
            'name' => 'Chicken Curry',
            'price' => 1895,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$saleCondition, $gstCondition],
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->subtotal())->toEqual(1895);
        expect($this->cart->get(1)->total())->toEqual(1845);
        expect($this->cart->subtotal())->toEqual(1845, 'Cart should have subtotal of 18.45');
        expect($this->cart->total())->toEqual(1845, 'Cart should have total of 18.45');
    });

    test('cart-level conditions survive database round-trip', function () {
        $this->cart->condition(Condition::percentage('GST', 10)->type('tax'));

        // Create a fresh cart instance pointing at the same DB row
        $events2 = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
        $events2->shouldReceive('dispatch', 'until');

        $cart2 = new Cart(
            new DatabaseDriver(
                MockCartModel::class,
                'session_id',
                'items',
                'conditions',
                'SAMPLESESSIONKEY',
            ),
            $events2,
            'cart',
            require (__DIR__.'/../Helpers/ConfigDatabaseMock.php')
        );

        $condition = $cart2->findCondition('GST');

        expect($condition)->not->toBeNull();
        expect($condition->name)->toBe('GST');
        expect($condition->value)->toBe('10%');
    });

    test('can clear a simple cart', function () {
        $this->cart->add(1, 'Sample Item', 10099, 2, []);

        expect($this->cart->isEmpty())->toBeFalse('Cart should not be empty');
        expect($this->cart->items()->count())->toEqual(1, 'Cart content should be 1');
        expect($this->cart->items()->first()->id)->toEqual(1, 'Item added has ID of 1 so first content ID should be 1');
        expect($this->cart->items()->first()->price)->toEqual(10099, 'Item added has price of 100.99 so first content price should be 100.99');
        expect(MockCartModel::all()->count())->toEqual(1, 'The carts database table should have 1 row');

        $this->cart->clear();

        expect($this->cart->isEmpty())->toBeTrue('Cart should be empty');
        expect($this->cart->items()->count())->toEqual(0, 'Cart content should be 0');
        expect(MockCartModel::all()->count())->toEqual(0, 'The carts database table should have 0 rows');
    });

    test('can clear cart conditions after clearing the cart', function () {
        $condition = Condition::percentage('10% Off', -10)->type('coupon');

        $this->cart->add(1, 'Sample Item', 10099, 2, []);
        $this->cart->condition($condition);

        $this->cart->clear();

        // This was throwing "Call to a member function save() on array"
        // because clear() replaced $this->session with a plain array
        expect(fn () => $this->cart->clearConditions())->not->toThrow(Error::class);
        expect($this->cart->conditions())->toBeEmpty();
    });
});
