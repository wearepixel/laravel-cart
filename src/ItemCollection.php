<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Illuminate\Support\Collection;

/**
 * @property mixed $id
 * @property string $name
 * @property int $price Unit price in minor units.
 * @property int|float $quantity
 * @property array<string, mixed> $attributes
 * @property mixed $conditions
 */
class ItemCollection extends Collection
{
    /**
     * The line total before conditions.
     */
    public function getPriceSum(): int
    {
        return Money::multiply($this->price, $this->quantity);
    }

    public function __get($name)
    {
        if ($this->has($name) || $name == 'model') {
            return ! is_null($this->get($name)) ? $this->get($name) : $this->getAssociatedModel();
        }

        return null;
    }

    /**
     * return the associated model of an item
     */
    protected function getAssociatedModel(): mixed
    {
        if (! $this->has('associatedModel')) {
            return null;
        }

        $associatedModel = $this->get('associatedModel');

        return with(new $associatedModel)->find($this->get('id'));
    }

    /**
     * check if item has conditions
     *
     * @return bool
     */
    public function hasConditions()
    {
        if (! isset($this['conditions'])) {
            return false;
        }
        if (is_array($this['conditions'])) {
            return count($this['conditions']) > 0;
        }
        $conditionInstance = 'Wearepixel\\Cart\\CartCondition';
        if ($this['conditions'] instanceof $conditionInstance) {
            return true;
        }

        return false;
    }

    /**
     * check if item has conditions
     *
     * @return mixed|null
     */
    public function getConditions()
    {
        if (! $this->hasConditions()) {
            return [];
        }

        $conditionsArray = [];

        $conditions = $this['conditions'];

        // check if we're already an array of CartConditions
        foreach ($conditions as $key => $condition) {
            if (is_object($condition) && $condition instanceof CartCondition) {
                return $conditions;
            }
        }

        $hasSubArray = false;

        foreach ($conditions as $key => $condition) {
            if (is_array($condition)) {
                $hasSubArray = true;
                $conditionsArray[] = new CartCondition($condition);
            } elseif ($condition instanceof CartCondition) {
                $conditionsArray[] = $condition;
            }
        }

        if (! $hasSubArray) {
            if ($conditions instanceof CartCondition) {
                return $conditions;
            }

            $conditionsArray[] = new CartCondition($conditions);
        }

        return $conditionsArray;
    }

    /**
     * The unit price after the item's conditions.
     */
    public function getPriceWithConditions(): int
    {
        $price = $this->price;

        foreach ($this->conditionList() as $condition) {
            $price = $condition->applyCondition($price);
        }

        return $price;
    }

    /**
     * The line total after the item's conditions.
     */
    public function getPriceSumWithConditions(): int
    {
        $conditions = $this->conditionList();

        $hasLimit = array_any($conditions, fn (CartCondition $c) => $c->getAppliesToQuantity() !== null);

        if (! $hasLimit) {
            return Money::multiply($this->getPriceWithConditions(), $this->quantity);
        }

        $wholeUnits = (int) floor($this->quantity);
        $total = 0;

        for ($unit = 1; $unit <= $wholeUnits; $unit++) {
            $total += $this->priceOfUnit($unit, $conditions);
        }

        $partOfUnit = $this->quantity - $wholeUnits;

        if ($partOfUnit > 0) {
            $total += Money::multiply($this->priceOfUnit($wholeUnits + 1, $conditions), $partOfUnit);
        }

        return $total;
    }

    /**
     * @param  list<CartCondition>  $conditions
     */
    private function priceOfUnit(int $unit, array $conditions): int
    {
        $price = $this->price;

        foreach ($conditions as $condition) {
            $limit = $condition->getAppliesToQuantity();

            if ($limit === null || $unit <= $limit) {
                $price = $condition->applyCondition($price);
            }
        }

        return $price;
    }

    /**
     * @return list<CartCondition>
     */
    private function conditionList(): array
    {
        $conditions = $this->getConditions();

        return is_array($conditions) ? array_values($conditions) : [$conditions];
    }
}
