<?php

declare(strict_types=1);

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidCouponException;
use Wearepixel\Cart\Shipping\ShippingRate;
use Wearepixel\Cart\Tax\TaxRule;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

function makeCart(): Cart
{
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    return new Cart(
        new SessionDriver(new SessionMock, 'TESTKEY'),
        $events,
        'cart'
    );
}

class TestCoupon extends Coupon
{
    protected function condition(): Condition
    {
        return Condition::percentage('SAVE10', -10);
    }

    public function isValid(): bool
    {
        return true;
    }
}

class InvalidTestCoupon extends Coupon
{
    protected function condition(): Condition
    {
        return Condition::percentage('EXPIRED', -10);
    }

    public function isValid(): bool
    {
        return false;
    }
}

class TestTax extends TaxRule
{
    protected function condition(): Condition
    {
        return Condition::percentage('GST', 10);
    }

    public function isApplicable(): bool
    {
        return true;
    }
}

class TestShipping extends ShippingRate
{
    protected function condition(): Condition
    {
        return Condition::fixed('Flat Rate', 1000)->onTotal();
    }

    public function isApplicable(): bool
    {
        return true;
    }
}

beforeEach(function () {
    $this->cart = makeCart();
    $this->cart->add(1, 'Widget', 10000, 1);
});

afterEach(fn () => Mockery::close());

describe('Cart first-class objects', function () {
    test('Cart::coupon() applies condition from a Coupon instance', function () {
        $this->cart->coupon(new TestCoupon);

        expect($this->cart->findCondition('SAVE10'))->toBeInstanceOf(Condition::class);
        expect($this->cart->subtotal())->toEqual(9000);
    });

    test('Cart::coupon() throws when coupon is invalid', function () {
        expect(fn () => $this->cart->coupon(new InvalidTestCoupon))
            ->toThrow(InvalidCouponException::class);
    });

    test('Cart::tax() applies condition from a TaxRule instance', function () {
        $this->cart->tax(new TestTax);

        expect($this->cart->findCondition('GST'))->toBeInstanceOf(Condition::class);
        expect($this->cart->subtotal())->toEqual(11000);
    });

    test('Cart::shipping() applies condition from a ShippingRate instance', function () {
        $this->cart->shipping(new TestShipping);

        expect($this->cart->findCondition('Flat Rate'))->toBeInstanceOf(Condition::class);
        expect($this->cart->total())->toEqual(11000);
    });

    test('raw Cart::condition() still works alongside first-class objects', function () {
        $this->cart->coupon(new TestCoupon);
        $this->cart->condition(Condition::fixed('Manual Discount', -500)->type('discount'));

        expect($this->cart->conditions()->count())->toBe(2);
    });
});
