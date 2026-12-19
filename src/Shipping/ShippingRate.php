<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Shipping;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidShippingRateException;

abstract class ShippingRate implements Conditionable
{
    abstract protected function condition(): Condition;

    abstract public function isApplicable(): bool;

    public function toCondition(): Condition
    {
        $condition = $this->condition();

        if (! $this->isApplicable()) {
            throw new InvalidShippingRateException("Shipping rate [{$condition->name}] is not applicable.");
        }

        return $condition->type('shipping');
    }
}
