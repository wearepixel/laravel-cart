<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Coupons;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidCouponException;

abstract class Coupon implements Conditionable
{
    abstract protected function condition(): Condition;

    abstract public function isValid(): bool;

    public function code(): string
    {
        return $this->condition()->name;
    }

    public function toCondition(): Condition
    {
        $condition = $this->condition();

        if (! $this->isValid()) {
            throw new InvalidCouponException("Coupon [{$condition->name}] is not valid.");
        }

        return $condition->type('coupon');
    }
}
