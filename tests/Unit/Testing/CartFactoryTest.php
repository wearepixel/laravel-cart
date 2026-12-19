<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Testing\CartFactory;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

function makeCartForFactory(): Cart
{
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    return new Cart(
        new SessionDriver(new SessionMock, 'TESTKEY'),
        $events,
        'cart'
    );
}

beforeEach(function () {
    $this->cart = makeCartForFactory();
    $this->factory = new CartFactory($this->cart);
});

afterEach(fn () => Mockery::close());

describe('CartFactory', function () {
    test('withItems adds N generic items to the cart', function () {
        $this->factory->withItems(3);

        expect($this->cart->items()->count())->toBe(3);
        expect($this->cart->quantity())->toBe(3);
    });

    test('withCondition adds a condition to the cart', function () {
        $condition = Condition::percentage('GST', 10)->type('tax');
        $this->factory->withCondition($condition);

        expect($this->cart->findCondition('GST'))->not->toBeNull();
    });

    test('methods are chainable', function () {
        $result = $this->factory->withItems(2)->withCondition(
            Condition::percentage('Discount', -5)->type('discount')
        );

        expect($result)->toBeInstanceOf(CartFactory::class);
        expect($this->cart->items()->count())->toBe(2);
        expect($this->cart->findCondition('Discount'))->not->toBeNull();
    });

    test('withItems generates unique item IDs', function () {
        $this->factory->withItems(3);
        $ids = $this->cart->items()->keys()->toArray();

        expect(array_unique($ids))->toHaveCount(3);
    });

    test('consecutive withItems calls produce unique IDs', function () {
        $this->factory->withItems(2)->withItems(2);

        $ids = $this->cart->items()->keys()->toArray();
        expect(array_unique($ids))->toHaveCount(4);
        expect($this->cart->items()->count())->toBe(4);
    });

    test('withCoupon adds a coupon condition to the cart', function () {
        $coupon = new class extends Coupon
        {
            protected string $code = 'SAVE10';
            protected string $value = '-10%';
            protected string $target = 'subtotal';

            public function isValid(): bool
            {
                return true;
            }
        };

        $this->factory->withCoupon($coupon);

        expect($this->cart->findCondition('SAVE10'))->not->toBeNull();
    });
});
