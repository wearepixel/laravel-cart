<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Exceptions\InvalidItemException;

/**
 * @implements Arrayable<string, mixed>
 */
final class CartItem implements Arrayable, JsonSerializable
{
    public const MINIMUM_QUANTITY = 0.1;

    /**
     * The model the item was associated with, loaded by the item's id.
     */
    public mixed $model {
        get => $this->associatedModel === null ? null : (new $this->associatedModel)->find($this->id);
    }

    /**
     * @param  int  $price  Unit price in minor units.
     * @param  list<Condition>  $conditions
     * @param  class-string|null  $associatedModel
     *
     * @throws InvalidItemException
     */
    public function __construct(
        public private(set) int|string $id,
        public private(set) string $name,
        public private(set) int $price,
        public private(set) int|float $quantity,
        public private(set) ItemAttributeCollection $attributes = new ItemAttributeCollection,
        public private(set) array $conditions = [],
        public private(set) ?string $associatedModel = null,
    ) {
        if ($id === '') {
            throw new InvalidItemException('The id field is required.');
        }

        if ($name === '') {
            throw new InvalidItemException('The name field is required.');
        }

        if ($price < 0) {
            throw new InvalidItemException('The price must be a whole number of minor units, such as 3000 for 30.00.');
        }

        if ($price > Money::MAX_AMOUNT) {
            throw new InvalidItemException('The price is too large.');
        }

        if ($quantity < self::MINIMUM_QUANTITY) {
            throw new InvalidItemException('The quantity must be at least '.self::MINIMUM_QUANTITY.'.');
        }

        if ((float) $price * $quantity > Money::MAX_AMOUNT) {
            throw new InvalidItemException('The price times the quantity is too large.');
        }

        if (is_float($quantity) && floor($quantity) === $quantity) {
            $this->quantity = (int) $quantity;
        }
    }

    /**
     * An item as a driver stored it, or null when the stored data is not an item this version wrote.
     */
    public static function fromStorage(mixed $data): ?self
    {
        if (! is_array($data)) {
            return null;
        }

        $id = $data['id'] ?? null;
        $name = $data['name'] ?? null;
        $price = $data['price'] ?? null;
        $quantity = $data['quantity'] ?? null;
        $associatedModel = $data['associatedModel'] ?? null;

        $isAnItem = (is_int($id) || is_string($id))
            && is_string($name)
            && is_int($price)
            && (is_int($quantity) || is_float($quantity))
            && ($associatedModel === null || is_string($associatedModel));

        if (! $isAnItem) {
            return null;
        }

        try {
            return new self(
                $id,
                $name,
                $price,
                $quantity,
                new ItemAttributeCollection($data['attributes'] ?? []),
                array_map(fn (array $condition) => Condition::fromArray($condition), $data['conditions'] ?? []),
                $associatedModel,
            );
        } catch (InvalidItemException|InvalidConditionException) {
            return null;
        }
    }

    /**
     * @param  array{name?: string, price?: int, quantity?: int|float, attributes?: ItemAttributeCollection, conditions?: list<Condition>, associatedModel?: ?string}  $changes
     *
     * @throws InvalidItemException
     */
    public function with(array $changes): self
    {
        return new self(...[
            'id' => $this->id,
            'name' => $this->name,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'attributes' => $this->attributes,
            'conditions' => $this->conditions,
            'associatedModel' => $this->associatedModel,
            ...$changes,
        ]);
    }

    public function hasConditions(): bool
    {
        return $this->conditions !== [];
    }

    /**
     * The line total before conditions.
     */
    public function subtotal(): int
    {
        return Money::multiply($this->price, $this->quantity);
    }

    /**
     * The unit price after the item's conditions.
     */
    public function unitPrice(): int
    {
        return $this->priceOfUnit(1, ignoreLimits: true);
    }

    /**
     * The line total after the item's conditions.
     */
    public function total(): int
    {
        $hasLimit = array_any($this->conditions, fn (Condition $c) => $c->appliesTo !== null);

        if (! $hasLimit) {
            return Money::multiply($this->unitPrice(), $this->quantity);
        }

        $wholeUnits = (int) floor($this->quantity);
        $total = 0;
        $unit = 1;

        // Units between one limit and the next share a price, so each run is priced once.
        foreach ([...$this->conditionLimits(), $wholeUnits] as $limit) {
            $lastOfRun = min($limit, $wholeUnits);

            if ($lastOfRun >= $unit) {
                $total = Money::whole($total + Money::multiply($this->priceOfUnit($unit), $lastOfRun - $unit + 1));
                $unit = $lastOfRun + 1;
            }
        }

        $partOfUnit = $this->quantity - $wholeUnits;

        if ($partOfUnit > 0) {
            $total = Money::whole($total + Money::multiply($this->priceOfUnit($wholeUnits + 1), $partOfUnit));
        }

        return $total;
    }

    /**
     * @return array{id: int|string, name: string, price: int, quantity: int|float, attributes: array<string, mixed>, conditions: list<array<string, mixed>>, associatedModel?: string}
     */
    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'price' => $this->price,
            'quantity' => $this->quantity,
            'attributes' => $this->attributes->toArray(),
            'conditions' => array_map(fn (Condition $c) => $c->toArray(), $this->conditions),
        ];

        if ($this->associatedModel !== null) {
            $data['associatedModel'] = $this->associatedModel;
        }

        return $data;
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @return list<int>
     */
    private function conditionLimits(): array
    {
        $limits = array_unique(array_filter(
            array_map(fn (Condition $c) => $c->appliesTo, $this->conditions),
            fn (?int $limit) => $limit !== null,
        ));

        sort($limits);

        return $limits;
    }

    private function priceOfUnit(int $unit, bool $ignoreLimits = false): int
    {
        $price = $this->price;

        foreach ($this->conditions as $condition) {
            $limit = $condition->appliesTo;

            if ($ignoreLimits || $limit === null || $unit <= $limit) {
                $price = $condition->apply($price);
            }
        }

        return $price;
    }
}
