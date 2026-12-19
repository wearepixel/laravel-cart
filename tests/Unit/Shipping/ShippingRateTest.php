<?php

declare(strict_types=1);

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Exceptions\InvalidShippingRateException;
use Wearepixel\Cart\Shipping\ShippingRate;

class FlatRateShipping extends ShippingRate
{
    protected string $name = 'Standard Shipping';
    protected string $value = '+1000';

    public function isApplicable(): bool
    {
        return true;
    }
}

class FreeShipping extends ShippingRate
{
    protected string $name = 'Free Shipping';
    protected string $value = '+0';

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
            protected string $name = 'Express';
            protected string $value = '+2500';
            protected string $target = 'subtotal';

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
            protected string $name = 'Conditional Shipping';
            protected string $value = '+1500';
            protected ?int $maximum = 10000;

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($rate->toCondition()->maximum)->toBe(10000);
    });
});
