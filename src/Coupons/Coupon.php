<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Coupons;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidCouponException;

abstract class Coupon implements Conditionable
{
    protected string $code;

    protected string $value;

    protected string $target = 'subtotal';

    protected ?int $minimum = null;

    protected ?int $maximum = null;

    abstract public function isValid(): bool;

    public function getCode(): string
    {
        return $this->code;
    }

    public function toCondition(): Condition
    {
        if (! $this->isValid()) {
            throw new InvalidCouponException("Coupon [{$this->code}] is not valid.");
        }

        $data = [
            'name' => $this->code,
            'type' => 'coupon',
            'value' => $this->value,
            'target' => $this->target,
        ];

        if ($this->minimum !== null) {
            $data['minimum'] = $this->minimum;
        }

        if ($this->maximum !== null) {
            $data['maximum'] = $this->maximum;
        }

        return Condition::fromArray($data);
    }
}
