<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Tax;

use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Conditionable;
use Wearepixel\Cart\Exceptions\InvalidTaxRuleException;

abstract class TaxRule implements Conditionable
{
    protected string $name;

    protected string $value;

    protected string $target = 'subtotal';

    protected ?int $minimum = null;

    protected ?int $maximum = null;

    abstract public function isApplicable(): bool;

    public function toCondition(): Condition
    {
        if (! $this->isApplicable()) {
            throw new InvalidTaxRuleException("Tax rule [{$this->name}] is not applicable.");
        }

        $data = [
            'name' => $this->name,
            'type' => 'tax',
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
