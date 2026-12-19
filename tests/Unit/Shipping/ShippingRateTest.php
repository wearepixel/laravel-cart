<?php

declare(strict_types=1);

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Exceptions\InvalidShippingRateException;
use Wearepixel\Cart\Shipping\ShippingRate;

class FlatRateShipping extends ShippingRate
{
    protected function condition(): Condition
    {
        return Condition::fixed('Standard Shipping', 1000)->onTotal();
    }

    public function isApplicable(): bool
    {
        return true;
    }
}

class FreeShipping extends ShippingRate
{
    protected function condition(): Condition
    {
        return Condition::fixed('Free Shipping', 0)->onTotal();
    }

    public function isApplicable(): bool
    {
        return false;
    }
}

describe('ShippingRate', function () {
    test('converts to a Condition', function () {
        $condition = (new FlatRateShipping)->toCondition();

        expect($condition)->toBeInstanceOf(Condition::class);
        expect($condition->name)->toBe('Standard Shipping');
        expect($condition->value)->toBe('1000');
        expect($condition->type)->toBe('shipping');
        expect($condition->target->value)->toBe('total');
    });

    test('isApplicable() returning false causes toCondition() to throw', function () {
        expect(fn () => (new FreeShipping)->toCondition())
            ->toThrow(InvalidShippingRateException::class);
    });

    test('supports subtotal as target', function () {
        $rate = new class extends ShippingRate
        {
            protected function condition(): Condition
            {
                return Condition::fixed('Express', 2500);
            }

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($rate->toCondition()->target->value)->toBe('subtotal');
    });

    test('supports maximum free shipping threshold', function () {
        $rate = new class extends ShippingRate
        {
            protected function condition(): Condition
            {
                return Condition::fixed('Conditional Shipping', 1500)->onTotal()->maximum(10000);
            }

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($rate->toCondition()->maximum)->toBe(10000);
    });
});
