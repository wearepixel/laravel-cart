<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Closure;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Assert;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Exceptions\InvalidItemException;
use Wearepixel\Cart\Exceptions\UnknownModelException;
use Wearepixel\Cart\Helpers\Helpers;
use Wearepixel\Cart\Shipping\ShippingRate;
use Wearepixel\Cart\Tax\TaxRule;
use Wearepixel\Cart\Testing\CartFactory;

class Cart
{
    protected CartDriver $driver;

    protected Dispatcher $events;

    protected string $instanceName;

    protected mixed $currentItemId;

    public function __construct(CartDriver $driver, Dispatcher $events, string $instanceName)
    {
        $this->driver = $driver;
        $this->events = $events;
        $this->instanceName = $instanceName;
        $this->currentItemId = null;

        $this->fireEvent('Created');
    }

    public static function extend(string $name, Closure $resolver): void
    {
        app('cart.manager')->extend($name, fn ($app) => $resolver($app['cart.manager']->sessionKey(), config('cart')));
    }

    public function getDriver(): CartDriver
    {
        return $this->driver;
    }

    /**
     * @internal For testing purposes only. Not intended for production use.
     */
    public function fake(): CartFactory
    {
        $this->driver = new NullDriver($this->driver->getSessionKey());

        return new CartFactory($this);
    }

    public function assertContains(int|string $id): void
    {
        Assert::assertTrue(
            $this->has($id),
            "Failed asserting that cart contains item [{$id}]."
        );
    }

    public function assertCount(int $count): void
    {
        Assert::assertCount(
            $count,
            $this->getContent(),
            "Failed asserting that cart has [{$count}] items."
        );
    }

    public function assertTotalQuantity(int|float $quantity): void
    {
        Assert::assertEqualsWithDelta(
            $quantity,
            (float) $this->getTotalQuantity(),
            0.0001,
            "Failed asserting that cart total quantity is [{$quantity}]."
        );
    }

    public function assertSubTotal(int $amount): void
    {
        Assert::assertSame(
            $amount,
            $this->getSubTotal(),
            "Failed asserting that cart subtotal is [{$amount}]."
        );
    }

    public function assertTotal(int $amount): void
    {
        Assert::assertSame(
            $amount,
            $this->getTotal(),
            "Failed asserting that cart total is [{$amount}]."
        );
    }

    public function assertConditionApplied(string $conditionName): void
    {
        Assert::assertNotNull(
            $this->getCondition($conditionName),
            "Failed asserting that condition [{$conditionName}] is applied to the cart."
        );
    }

    public function assertEmpty(): void
    {
        Assert::assertTrue(
            $this->isEmpty(),
            'Failed asserting that the cart is empty.'
        );
    }

    public function assertNotEmpty(): void
    {
        Assert::assertFalse(
            $this->isEmpty(),
            'Failed asserting that the cart is not empty.'
        );
    }

    public function getSessionKey(): string
    {
        return $this->driver->getSessionKey();
    }

    public function setSessionKey(string $sessionKey): void
    {
        $this->driver->setSessionKey($sessionKey);
    }

    public function getInstanceName(): string
    {
        return $this->instanceName;
    }

    public function get(int|string $itemId): ?CartItem
    {
        return $this->getContent()->get($itemId);
    }

    public function has($itemId): bool
    {
        return $this->getContent()->has($itemId);
    }

    /**
     * Adding an id that is already in the cart adds to its quantity and replaces its other details.
     *
     * @param  int|string|array  $id  An id, one item as an array, or a list of items as arrays.
     * @param  int|null  $price  Unit price in minor units, such as 3000 for 30.00. Anything else is rejected.
     * @param  class-string|null  $associatedModel
     *
     * @throws InvalidItemException
     * @throws InvalidConditionException
     */
    public function add(
        string|int|array $id,
        ?string $name = null,
        mixed $price = null,
        mixed $quantity = null,
        array $attributes = [],
        array|CartCondition $conditions = [],
        ?string $associatedModel = null
    ): self {
        if (is_array($id)) {
            foreach (Helpers::isMultiArray($id) ? $id : [$id] as $item) {
                $this->add(
                    $item['id'] ?? '',
                    $item['name'] ?? null,
                    $item['price'] ?? null,
                    $item['quantity'] ?? null,
                    $item['attributes'] ?? [],
                    $item['conditions'] ?? [],
                    $item['associatedModel'] ?? null,
                );
            }

            return $this;
        }

        $item = new CartItem(
            $id,
            $name ?? '',
            $this->toPrice($price),
            $this->toQuantity($quantity),
            new ItemAttributeCollection($attributes),
            $this->toConditions($conditions),
            $associatedModel ?: null,
        );

        if ($this->has($id)) {
            $this->update($id, [
                'name' => $item->name,
                'price' => $item->price,
                'quantity' => $item->quantity,
                'attributes' => $item->attributes,
                'conditions' => $item->conditions,
                ...($item->associatedModel === null ? [] : ['associatedModel' => $item->associatedModel]),
            ]);
        } else {
            $this->addItem($item);
        }

        $this->currentItemId = $id;

        return $this;
    }

    /**
     * Changes an item's name, price, quantity, attributes, conditions or associatedModel.
     *
     * A bare quantity is added to the current one: 2 or '+2' adds, '-2' removes.
     * Pass ['relative' => false, 'value' => 5] to set it.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidItemException
     * @throws InvalidConditionException
     */
    public function update(int|string $id, array $data): bool
    {
        if (! $item = $this->get($id)) {
            return false;
        }

        if ($this->fireEvent('Updating', 'item', $data) === false) {
            return false;
        }

        $changes = [];

        foreach ($data as $key => $value) {
            $changes[$key] = match ($key) {
                'name' => $value,
                'price' => $this->toPrice($value),
                'quantity' => $this->updatedQuantity($item, $value),
                'attributes' => new ItemAttributeCollection($value),
                'conditions' => $this->toConditions($value),
                'associatedModel' => $value,
                default => throw new InvalidItemException("An item has no [{$key}] to update. Extra data belongs in its attributes."),
            };
        }

        $item = $item->with($changes);

        $cart = $this->getContent();
        $cart->put($id, $item);
        $this->save($cart);
        $this->fireEvent('Updated', 'item', $item);

        return true;
    }

    public function addItemCondition(int|string $itemId, CartCondition $condition): self
    {
        if ($item = $this->get($itemId)) {
            $this->update($itemId, ['conditions' => [...$item->conditions, $condition]]);
        }

        return $this;
    }

    public function remove($id): bool
    {
        $cart = $this->getContent();

        if ($this->fireEvent('Removing', 'item', $id) === false) {
            return false;
        }

        $cart->forget($id);
        $this->save($cart);
        $this->fireEvent('Removed', 'item', $id);

        return true;
    }

    public function clear(): bool
    {
        if ($this->fireEvent('Clearing') === false) {
            return false;
        }

        $this->driver->flush();
        $this->fireEvent('Cleared');

        return true;
    }

    public function clearItems(): bool
    {
        if ($this->fireEvent('Clearing') === false) {
            return false;
        }

        $this->driver->clearItems();
        $this->fireEvent('Cleared');

        return true;
    }

    public function condition(array|CartCondition $condition): self
    {
        if (is_array($condition)) {
            foreach ($condition as $c) {
                $this->condition($c);
            }

            return $this;
        }

        $conditions = $this->getConditions();

        if ($condition->getOrder() === 0) {
            $last = $conditions->last();
            $condition->setOrder(! is_null($last) ? $last->getOrder() + 1 : 1);
        }

        $conditions->put($condition->getName(), $condition);

        $conditions = $conditions->reject(fn ($c) => empty($c))
            ->sortBy(fn ($c) => $c->getOrder());

        $this->saveConditions($conditions);

        return $this;
    }

    public function coupon(Coupon $coupon): self
    {
        return $this->condition($coupon->toCondition());
    }

    public function tax(TaxRule $taxRule): self
    {
        return $this->condition($taxRule->toCondition());
    }

    public function shipping(ShippingRate $shippingRate): self
    {
        return $this->condition($shippingRate->toCondition());
    }

    public function getConditions(bool $array = false, bool $active = false): CartConditionCollection|array
    {
        $conditions = new CartConditionCollection($this->driver->getConditions());

        $conditions = $conditions->reject(fn ($c) => empty($c))
            ->transform(fn ($c) => $c instanceof CartCondition ? $c : new CartCondition($c));

        if ($active) {
            $applied = $this->calculate()['conditionValues'];

            return $conditions->filter(fn (CartCondition $c) => array_key_exists($c->getName(), $applied));
        }

        return $array
            ? $conditions->map(fn (CartCondition $c) => $c->toArray())->toArray()
            : $conditions;
    }

    public function getCondition($conditionName): ?CartCondition
    {
        return $this->getConditions()->get($conditionName);
    }

    public function getConditionsByType(string $type): CartConditionCollection
    {
        return $this->getConditions()->filter(fn (CartCondition $c) => $c->getType() === $type);
    }

    public function removeConditionsByType(string $type): void
    {
        $this->getConditionsByType($type)->each(fn ($c) => $this->removeCartCondition($c->getName()));
    }

    public function removeCartCondition($conditionName): void
    {
        $conditions = $this->getConditions();
        $conditions->pull($conditionName);
        $this->saveConditions($conditions);
    }

    public function removeItemCondition(int|string $itemId, string $conditionName): bool
    {
        if (! $item = $this->get($itemId)) {
            return false;
        }

        return $this->update($itemId, [
            'conditions' => array_filter($item->conditions, fn (CartCondition $c) => $c->getName() !== $conditionName),
        ]);
    }

    public function clearItemConditions(int|string $itemId): bool
    {
        return $this->update($itemId, ['conditions' => []]);
    }

    public function clearCartConditions(): void
    {
        $this->driver->putConditions([]);
    }

    public function clearAllConditions(): void
    {
        $this->getContent()->each(fn (CartItem $item) => $this->clearItemConditions($item->id));
        $this->clearCartConditions();
    }

    public function getSubTotalWithoutConditions(): int
    {
        return $this->getContent()->sum(fn (CartItem $item) => $item->getPriceSum());
    }

    public function getSubTotal(): int
    {
        return $this->calculate()['subtotal'];
    }

    public function getTotal(): int
    {
        return $this->calculate()['total'];
    }

    /**
     * The amount the condition added to or removed from the cart, or 0 when it did not apply.
     */
    public function getCalculatedValueForCondition(string $conditionName): int
    {
        return $this->calculate()['conditionValues'][$conditionName] ?? 0;
    }

    /**
     * Subtotal conditions apply in order to the sum of the line totals, then total conditions to the subtotal.
     *
     * @return array{subtotal: int, total: int, conditionValues: array<string, int>}
     */
    private function calculate(): array
    {
        $conditionValues = [];

        $lineTotals = $this->getContent()->sum(fn (CartItem $item) => $item->getPriceSumWithConditions());

        $apply = function (string $target, int $amount) use (&$conditionValues): int {
            $conditions = $this->getConditions()
                ->filter(fn (CartCondition $c) => $c->getTarget() === $target)
                ->filter(fn (CartCondition $c) => $c->getMinimum() === null || $c->getMinimum() <= $amount)
                ->filter(fn (CartCondition $c) => $c->getMaximum() === null || $c->getMaximum() >= $amount)
                ->sortBy(fn (CartCondition $c) => $c->getOrder());

            foreach ($conditions as $condition) {
                $amount = $condition->applyCondition($amount);
                $conditionValues[$condition->getName()] = $condition->getCalculatedValue();
            }

            return $amount;
        };

        $subTotal = $apply('subtotal', $lineTotals);
        $total = $apply('total', $subTotal);

        return ['subtotal' => $subTotal, 'total' => $total, 'conditionValues' => $conditionValues];
    }

    public function getTotalQuantity(): int|float
    {
        return $this->getContent()->sum(fn (CartItem $item) => $item->quantity);
    }

    /**
     * @return CartCollection<int|string, CartItem>
     */
    public function getContent(): CartCollection
    {
        return (new CartCollection($this->driver->getItems()))
            ->map(fn ($item) => CartItem::fromStorage($item))
            ->filter();
    }

    public function isEmpty(): bool
    {
        return $this->getContent()->isEmpty();
    }

    /**
     * Sets the model of the item added last.
     *
     * @param  class-string|object  $model
     *
     * @throws UnknownModelException
     */
    public function associate(string|object $model): self
    {
        $class = is_object($model) ? $model::class : $model;

        if (! class_exists($class)) {
            throw new UnknownModelException("The supplied model {$class} does not exist.");
        }

        if ($this->currentItemId !== null) {
            $this->update($this->currentItemId, ['associatedModel' => $class]);
        }

        return $this;
    }

    /**
     * @throws InvalidItemException
     */
    private function toPrice(mixed $price): int
    {
        if (! is_int($price)) {
            throw new InvalidItemException('The price must be a whole number of minor units, such as 3000 for 30.00.');
        }

        return $price;
    }

    /**
     * @throws InvalidItemException
     */
    private function toQuantity(mixed $quantity): float
    {
        if ($quantity === null || $quantity === '') {
            throw new InvalidItemException('The quantity field is required.');
        }

        if (! is_numeric($quantity)) {
            throw new InvalidItemException('The item is not valid.');
        }

        return (float) $quantity;
    }

    /**
     * @throws InvalidItemException
     */
    private function updatedQuantity(CartItem $item, mixed $value): int|float
    {
        if (is_array($value) && ($value['relative'] ?? false) !== true) {
            return $this->toQuantity($value['value'] ?? null);
        }

        $value = is_array($value) ? $value['value'] ?? null : $value;

        $change = $this->toQuantity(str_replace(['-', '+'], '', (string) $value));

        if (! str_contains((string) $value, '-')) {
            return $item->quantity + $change;
        }

        return $item->quantity - $change > 0 ? $item->quantity - $change : $item->quantity;
    }

    /**
     * @return list<CartCondition>
     *
     * @throws InvalidConditionException
     */
    private function toConditions(mixed $conditions): array
    {
        if ($conditions instanceof CartCondition) {
            return [$conditions];
        }

        if (! is_array($conditions) || $conditions === []) {
            return [];
        }

        $isList = is_array(reset($conditions)) || reset($conditions) instanceof CartCondition;

        return array_values(array_map(
            fn ($condition) => $condition instanceof CartCondition ? $condition : new CartCondition($condition),
            $isList ? $conditions : [$conditions],
        ));
    }

    protected function addItem(CartItem $item): bool
    {
        if ($this->fireEvent('Adding', 'item', $item) === false) {
            return false;
        }

        $cart = $this->getContent();
        $cart->put($item->id, $item);
        $this->save($cart);
        $this->fireEvent('Added', 'item', $item);

        return true;
    }

    protected function save(CartCollection $cart): void
    {
        $this->driver->putItems($this->serializeItems($cart));
    }

    protected function saveConditions(CartConditionCollection $conditions): void
    {
        $this->driver->putConditions($this->serializeConditions($conditions));
    }

    private function serializeItems(CartCollection $cart): array
    {
        return $cart->map(fn (CartItem $item) => $item->toArray())->all();
    }

    private function serializeConditions(CartConditionCollection $conditions): array
    {
        return $conditions->map(fn (CartCondition $c) => $c->toArray())->all();
    }

    protected function fireEvent(string $name, ?string $type = null, mixed $data = null): mixed
    {
        $eventData = [
            'session_key' => $this->driver->getSessionKey(),
            'session_driver' => $this->driver->getDriverName(),
            'session_model' => $this->driver->getSessionModel(),
        ];

        if ($type) {
            $eventData[$type] = $data;
        }

        return $this->events->dispatch('LaravelCart.'.$name, [$eventData, $this], true);
    }
}
