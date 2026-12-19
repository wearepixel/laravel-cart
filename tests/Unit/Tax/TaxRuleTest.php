<?php

declare(strict_types=1);

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Exceptions\InvalidTaxRuleException;
use Wearepixel\Cart\Tax\TaxRule;

class AuGst extends TaxRule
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

class NotApplicableTax extends TaxRule
{
    protected function condition(): Condition
    {
        return Condition::percentage('VAT', 20);
    }

    public function isApplicable(): bool
    {
        return false;
    }
}

describe('TaxRule', function () {
    test('converts to a Condition', function () {
        $condition = (new AuGst)->toCondition();

        expect($condition)->toBeInstanceOf(Condition::class);
        expect($condition->name)->toBe('GST');
        expect($condition->value)->toBe('10%');
        expect($condition->type)->toBe('tax');
        expect($condition->target->value)->toBe('subtotal');
    });

    test('isApplicable() returning false causes toCondition() to throw', function () {
        expect(fn () => (new NotApplicableTax)->toCondition())
            ->toThrow(InvalidTaxRuleException::class);
    });

    test('supports total as target', function () {
        $tax = new class extends TaxRule
        {
            protected function condition(): Condition
            {
                return Condition::percentage('Sales Tax', 8)->onTotal();
            }

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($tax->toCondition()->target->value)->toBe('total');
    });

    test('supports minimum threshold', function () {
        $tax = new class extends TaxRule
        {
            protected function condition(): Condition
            {
                return Condition::percentage('Luxury Tax', 15)->minimum(50000);
            }

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($tax->toCondition()->minimum)->toBe(50000);
    });
});
