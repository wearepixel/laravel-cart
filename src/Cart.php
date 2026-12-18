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
use Wearepixel\Cart\Validators\CartItemValidator;

class Cart
{
    private const MINIMUM_QUANTITY = 0.1;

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

    public function get($itemId): ?ItemCollection
    {
        return $this->getContent()->get($itemId);
    }

    public function has($itemId): bool
    {
        return $this->getContent()->has($itemId);
    }

    /**
     * @param  int|null  $price  Unit price in minor units, such as 3000 for 30.00. Anything else is rejected.
     *
     * @throws InvalidItemException
     */
    public function add(
        string|int|array $id,
        ?string $name = null,
        mixed $price = null,
        int|float|null $quantity = null,
        array $attributes = [],
        array|CartCondition $conditions = [],
        ?string $associatedModel = null
    ): self {
        if (is_array($id)) {
            if (Helpers::isMultiArray($id)) {
                foreach ($id as $item) {
                    $this->add(
                        $item['id'],
                        $item['name'],
                        $item['price'] ?? null,
                        $item['quantity'],
                        Helpers::issetAndHasValueOrAssignDefault($item['attributes'], []),
                        Helpers::issetAndHasValueOrAssignDefault($item['conditions'], []),
                        Helpers::issetAndHasValueOrAssignDefault($item['associatedModel'], null)
                    );
                }
            } else {
                $this->add(
                    $id['id'],
                    $id['name'],
                    $id['price'] ?? null,
                    $id['quantity'],
                    Helpers::issetAndHasValueOrAssignDefault($id['attributes'], []),
                    Helpers::issetAndHasValueOrAssignDefault($id['conditions'], []),
                    Helpers::issetAndHasValueOrAssignDefault($id['associatedModel'], null)
                );
            }

            return $this;
        }

        $data = [
            'id' => $id,
            'name' => $name,
            'price' => $price,
            'quantity' => $quantity,
            'attributes' => new ItemAttributeCollection($attributes),
            'conditions' => $this->toConditions($conditions),
        ];

        if (isset($associatedModel) && $associatedModel !== '') {
            $data['associatedModel'] = $associatedModel;
        }

        $item = $this->validate($data);

        if ($this->get($id)) {
            $this->update($id, $item);
        } else {
            $this->addItem($id, $item);
        }

        $this->currentItemId = $id;
        $this->removeInvalidItems();

        return $this;
    }

    public function removeInvalidItems(): bool
    {
        foreach ($this->getContent() as $index => $cart) {
            if (! isset($cart['id'], $cart['name'], $cart['quantity'])) {
                $this->remove($index);
            }
        }

        return true;
    }

    public function update(int|string $id, array $data): bool
    {
        if ($this->fireEvent('Updating', 'item', $data) === false) {
            return false;
        }

        $cart = $this->getContent();
        $item = $cart->get($id);

        foreach ($data as $key => $value) {
            if ($key === 'quantity') {
                if (is_array($value)) {
                    if (isset($value['relative']) && $value['relative'] === true) {
                        $item = $this->updateQuantityRelative($item, $key, $value['value']);
                    } else {
                        $item = $this->updateQuantityNotRelative($item, $key, $value['value']);
                    }
                } else {
                    $item = $this->updateQuantityRelative($item, $key, $value);
                }
            } elseif ($key === 'attributes') {
                $item[$key] = new ItemAttributeCollection($value);
            } elseif ($key === 'price') {
                $this->assertPriceIsInMinorUnits($value);
                $item[$key] = $value;
            } elseif ($key === 'conditions') {
                $item[$key] = $this->toConditions($value);
            } else {
                $item[$key] = $value;
            }
        }

        $cart->put($id, $item);
        $this->save($cart);
        $this->fireEvent('Updated', 'item', $item);

        return true;
    }

    public function addItemCondition($productId, $itemCondition): self
    {
        if ($product = $this->get($productId)) {
            $conditionInstance = CartCondition::class;

            if ($itemCondition instanceof $conditionInstance) {
                $itemConditionTempHolder = $product['conditions'];

                if (is_array($itemConditionTempHolder)) {
                    array_push($itemConditionTempHolder, $itemCondition);
                } else {
                    $itemConditionTempHolder = $itemCondition;
                }

                $this->update($productId, ['conditions' => $itemConditionTempHolder]);
            }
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

    public function removeItemCondition($itemId, $conditionName): bool
    {
        if (! $item = $this->getContent()->get($itemId)) {
            return false;
        }

        if ($this->itemHasConditions($item)) {
            $tempConditionsHolder = $item['conditions'];

            if (is_array($tempConditionsHolder)) {
                foreach ($tempConditionsHolder as $k => $condition) {
                    if ($condition->getName() === $conditionName) {
                        unset($tempConditionsHolder[$k]);
                    }
                }
                $item['conditions'] = $tempConditionsHolder;
            } else {
                if ($item['conditions'] instanceof CartCondition) {
                    if ($tempConditionsHolder->getName() === $conditionName) {
                        $item['conditions'] = [];
                    }
                }
            }
        }

        $this->update($itemId, ['conditions' => $item['conditions']]);

        return true;
    }

    public function clearItemConditions($itemId): bool
    {
        if (! $this->getContent()->get($itemId)) {
            return false;
        }

        $this->update($itemId, ['conditions' => []]);

        return true;
    }

    public function clearCartConditions(): void
    {
        $this->driver->putConditions([]);
    }

    public function clearAllConditions(): void
    {
        $this->getContent()->each(fn ($item) => $this->clearItemConditions($item->id));
        $this->clearCartConditions();
    }

    public function getSubTotalWithoutConditions(): int
    {
        return $this->getContent()->sum(fn (ItemCollection $item) => $item->getPriceSum());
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

        $lineTotals = $this->getContent()->sum(fn (ItemCollection $item) => $item->getPriceSumWithConditions());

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
        $items = $this->getContent();

        if ($items->isEmpty()) {
            return 0;
        }

        return $items->sum(fn ($item) => $item['quantity']);
    }

    public function getContent(): CartCollection
    {
        return (new CartCollection($this->driver->getItems()))
            ->transform(function ($item) {
                if ($item instanceof ItemCollection) {
                    return $item;
                }

                if (is_array($item) && isset($item['attributes']) && is_array($item['attributes'])) {
                    $item['attributes'] = new ItemAttributeCollection($item['attributes']);
                }

                if (is_array($item) && isset($item['conditions']) && is_array($item['conditions'])) {
                    $item['conditions'] = array_map(
                        fn ($c) => is_array($c) ? new CartCondition($c) : $c,
                        $item['conditions']
                    );
                }

                return new ItemCollection($item);
            })
            ->reject(fn ($item) => ! ($item instanceof ItemCollection) || ! is_int($item->get('price')));
    }

    public function isEmpty(): bool
    {
        return $this->getContent()->isEmpty();
    }

    public function associate(mixed $model): self
    {
        if (is_string($model) && ! class_exists($model)) {
            throw new UnknownModelException("The supplied model {$model} does not exist.");
        }

        $cart = $this->getContent();
        $item = $cart->pull($this->currentItemId);
        $item['associatedModel'] = $model;
        $cart->put($this->currentItemId, new ItemCollection($item));
        $this->save($cart);

        return $this;
    }

    protected function validate(array $item): array
    {
        $rules = [
            'id' => 'required',
            'name' => 'required',
            'quantity' => 'required|numeric|min:'.self::MINIMUM_QUANTITY,
        ];

        $validator = CartItemValidator::make($item, $rules);

        if ($validator->fails()) {
            if ($validator->errors()->first('id') === 'validation.required') {
                throw new InvalidItemException('The id field is required.');
            }
            if ($validator->errors()->first('name') === 'validation.required') {
                throw new InvalidItemException('The name field is required.');
            }
            if ($validator->errors()->first('quantity') === 'validation.min.numeric') {
                throw new InvalidItemException('The quantity must be at least 0.1.');
            }
            if ($validator->errors()->first('quantity') === 'validation.required') {
                throw new InvalidItemException('The quantity field is required.');
            }

            throw new InvalidItemException('The item is not valid.');
        }

        $this->assertPriceIsInMinorUnits($item['price'] ?? null);

        $item['quantity'] = $this->toQuantity($item['quantity']);

        return $item;
    }

    /**
     * @throws InvalidItemException
     */
    private function assertPriceIsInMinorUnits(mixed $price): void
    {
        if (! is_int($price) || $price < 0) {
            throw new InvalidItemException('The price must be a whole number of minor units, such as 3000 for 30.00.');
        }

        if ($price > Money::MAX_AMOUNT) {
            throw new InvalidItemException('The price is too large.');
        }
    }

    private function toQuantity(mixed $quantity): int|float
    {
        $quantity = (float) $quantity;

        if ($quantity < self::MINIMUM_QUANTITY) {
            throw new InvalidItemException('The quantity must be at least '.self::MINIMUM_QUANTITY.'.');
        }

        return floor($quantity) === $quantity ? (int) $quantity : $quantity;
    }

    /**
     * @return CartCondition|list<CartCondition>
     *
     * @throws InvalidConditionException
     */
    private function toConditions(mixed $conditions): CartCondition|array
    {
        if ($conditions instanceof CartCondition) {
            return $conditions;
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

    protected function addItem(int|string $id, array $item): bool
    {
        if ($this->fireEvent('Adding', 'item', $item) === false) {
            return false;
        }

        $cart = $this->getContent();
        $cart->put($id, new ItemCollection($item));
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
        return $cart->map(function (ItemCollection $item) {
            $data = $item->toArray();

            $conditions = $item['conditions'] ?? [];

            if ($conditions instanceof CartCondition) {
                $data['conditions'] = [$conditions->toArray()];
            } elseif (is_array($conditions) || $conditions instanceof \Traversable) {
                $data['conditions'] = collect($conditions)
                    ->map(fn ($c) => $c instanceof CartCondition ? $c->toArray() : $c)
                    ->toArray();
            } else {
                $data['conditions'] = [];
            }

            if ($item['attributes'] instanceof ItemAttributeCollection) {
                $data['attributes'] = $item['attributes']->toArray();
            }

            return $data;
        })->toArray();
    }

    private function serializeConditions(CartConditionCollection $conditions): array
    {
        return $conditions->map(fn (CartCondition $c) => $c->toArray())->all();
    }

    protected function itemHasConditions(ItemCollection $item): bool
    {
        if (! isset($item['conditions'])) {
            return false;
        }

        if (is_array($item['conditions'])) {
            return count($item['conditions']) > 0;
        }

        return $item['conditions'] instanceof CartCondition;
    }

    protected function updateQuantityRelative(ItemCollection $item, string $key, mixed $value): ItemCollection
    {
        $isDecrease = str_contains((string) $value, '-');
        $change = (float) str_replace(['-', '+'], '', (string) $value);

        if (! $isDecrease) {
            $item[$key] = $this->toQuantity($item[$key] + $change);
        } elseif ($item[$key] - $change > 0) {
            $item[$key] = $this->toQuantity($item[$key] - $change);
        }

        return $item;
    }

    protected function updateQuantityNotRelative(ItemCollection $item, string $key, mixed $value): ItemCollection
    {
        $item[$key] = $this->toQuantity($value);

        return $item;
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
