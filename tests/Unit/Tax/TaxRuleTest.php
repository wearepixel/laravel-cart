<?php

declare(strict_types=1);

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Exceptions\InvalidTaxRuleException;
use Wearepixel\Cart\Tax\TaxRule;

class AuGst extends TaxRule
{
    protected string $name = 'GST';
    protected string $value = '10%';

    public function isApplicable(): bool
    {
        return true;
    }
}

class NotApplicableTax extends TaxRule
{
    protected string $name = 'VAT';
    protected string $value = '20%';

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
            protected string $name = 'Sales Tax';
            protected string $value = '8%';
            protected string $target = 'total';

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
            protected string $name = 'Luxury Tax';
            protected string $value = '15%';
            protected ?int $minimum = 50000;

            public function isApplicable(): bool
            {
                return true;
            }
        };

        expect($tax->toCondition()->minimum)->toBe(50000);
    });
});
