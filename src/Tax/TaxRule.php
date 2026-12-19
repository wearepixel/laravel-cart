<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Tax;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidTaxRuleException;

abstract class TaxRule implements Conditionable
{
    abstract protected function condition(): Condition;

    abstract public function isApplicable(): bool;

    public function toCondition(): Condition
    {
        $condition = $this->condition();

        if (! $this->isApplicable()) {
            throw new InvalidTaxRuleException("Tax rule [{$condition->name}] is not applicable.");
        }

        return $condition->type('tax');
    }
}
