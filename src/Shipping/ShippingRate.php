<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Shipping;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidShippingRateException;

abstract class ShippingRate implements Conditionable
{
    protected string $name;

    protected string $value;

    protected string $target = 'total';

    protected ?int $minimum = null;

    protected ?int $maximum = null;

    abstract public function isApplicable(): bool;

    public function toCondition(): Condition
    {
        if (! $this->isApplicable()) {
            throw new InvalidShippingRateException("Shipping rate [{$this->name}] is not applicable.");
        }

        $data = [
            'name' => $this->name,
            'type' => 'shipping',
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
