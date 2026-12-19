<?php

declare(strict_types=1);

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Exceptions\InvalidCouponException;

class AlwaysValidCoupon extends Coupon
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

class NeverValidCoupon extends Coupon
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

describe('Coupon', function () {
    test('converts to a Condition', function () {
        $condition = (new AlwaysValidCoupon)->toCondition();

        expect($condition)->toBeInstanceOf(Condition::class);
        expect($condition->name)->toBe('SAVE10');
        expect($condition->value)->toBe('-10%');
        expect($condition->type)->toBe('coupon');
        expect($condition->target->value)->toBe('subtotal');
    });

    test('respects custom target', function () {
        $coupon = new class extends Coupon
        {
            protected function condition(): Condition
            {
                return Condition::percentage('TOTAL10', -10)->onTotal();
            }

            public function isValid(): bool
            {
                return true;
            }
        };

        expect($coupon->toCondition()->target->value)->toBe('total');
    });

    test('includes minimum in condition when set', function () {
        $coupon = new class extends Coupon
        {
            protected function condition(): Condition
            {
                return Condition::percentage('BIG10', -10)->minimum(10000);
            }

            public function isValid(): bool
            {
                return true;
            }
        };

        expect($coupon->toCondition()->minimum)->toBe(10000);
    });

    test('isValid() returning false causes toCondition() to throw', function () {
        expect(fn () => (new NeverValidCoupon)->toCondition())
            ->toThrow(InvalidCouponException::class);
    });

    test('code returns the coupon code', function () {
        expect((new AlwaysValidCoupon)->code())->toBe('SAVE10');
    });
});
