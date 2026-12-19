<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;
use Wearepixel\Cart\Contracts\Buyable;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Events\CartCleared;
use Wearepixel\Cart\Events\CartClearing;
use Wearepixel\Cart\Events\ItemAdded;
use Wearepixel\Cart\Events\ItemAdding;
use Wearepixel\Cart\Events\ItemRemoved;
use Wearepixel\Cart\Events\ItemRemoving;
use Wearepixel\Cart\Events\ItemUpdated;
use Wearepixel\Cart\Events\ItemUpdating;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Exceptions\InvalidItemException;
use Wearepixel\Cart\Exceptions\UnknownModelException;
use Wearepixel\Cart\Helpers\Helpers;
use Wearepixel\Cart\Shipping\ShippingRate;
use Wearepixel\Cart\Tax\TaxRule;
use Wearepixel\Cart\Testing\CartFactory;

class Cart
{
    public const DEFAULT_INSTANCE = 'cart';

    protected CartDriver $driver;

    protected Dispatcher $events;

    private string|Closure $key;

    private static ?Closure $keyResolver = null;

    /**
     * @var (Closure(int, string, string): string)|null
     */
    private static ?Closure $formatter = null;

    protected string $instanceName;

    protected mixed $currentItemId = null;

    /**
     * @param  string|Closure(): string  $key  What the cart is stored under. A closure is asked each time, so the cart follows a login.
     */
    final public function __construct(CartDriver $driver, Dispatcher $events, string|Closure $key, string $instanceName = self::DEFAULT_INSTANCE)
    {
        if ($instanceName === '') {
            throw new InvalidArgumentException('A cart needs a name.');
        }

        $this->driver = $driver;
        $this->events = $events;
        $this->key = $key;
        $this->instanceName = $instanceName;
    }

    public static function extend(string $name, Closure $resolver): void
    {
        app('cart.manager')->extend($name, $resolver);
    }

    /**
     * Decides what the default cart is stored under, in place of the session and the logged-in user.
     * Return null to fall back to them. Pass null to remove the resolver.
     *
     * @param  (Closure(Container): ?string)|null  $resolver
     */
    public static function resolveKeyUsing(?Closure $resolver): void
    {
        self::$keyResolver = $resolver;
    }

    public static function keyResolver(): ?Closure
    {
        return self::$keyResolver;
    }

    public function driver(): CartDriver
    {
        return $this->driver;
    }

    public function key(): string
    {
        return $this->key instanceof Closure ? ($this->key)() : $this->key;
    }

    /**
     * The same cart stored under another key, such as one for an order or a customer.
     */
    public function forKey(string $key): static
    {
        return new static($this->driver, $this->events, $key, $this->instanceName);
    }

    /**
     * Another cart for the same visitor, such as a wishlist. It has its own items and conditions.
     */
    public function instance(string $name): static
    {
        return new static($this->driver, $this->events, $this->key, $name);
    }

    public function instanceName(): string
    {
        return $this->instanceName;
    }

    /**
     * The names of the carts stored for this visitor.
     *
     * @return list<string>
     */
    public function instances(): array
    {
        return array_map(strval(...), array_keys($this->driver->get($this->key())));
    }

    /**
     * Adds another cart's items and conditions to this one. An item in both has its quantities added
     * together and takes the other cart's details; a condition in both is replaced. The other cart is left as it is.
     */
    public function merge(self $from): static
    {
        if ($from->key() === $this->key() && $from->instanceName === $this->instanceName) {
            return $this;
        }

        foreach ($from->items() as $item) {
            $this->put($item);
        }

        foreach ($from->conditions() as $condition) {
            $this->condition($condition);
        }

        return $this;
    }

    /**
     * Moves another cart's items and conditions into this one, as merge() adds them.
     * An item a listener stops from being added stays in the other cart.
     */
    public function absorb(self $from): static
    {
        if ($from->key() === $this->key() && $from->instanceName === $this->instanceName) {
            return $this;
        }

        $left = $from->items()->reject(fn (CartItem $item) => $this->put($item));

        foreach ($from->conditions() as $condition) {
            $this->condition($condition);
        }

        $from->save($left);
        $from->store('conditions', []);

        return $this;
    }

    /**
     * @internal For testing purposes only. Not intended for production use.
     */
    public function fake(): CartFactory
    {
        $this->driver = new NullDriver;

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
            $this->items(),
            "Failed asserting that cart has [{$count}] items."
        );
    }

    public function assertTotalQuantity(int|float $quantity): void
    {
        Assert::assertEqualsWithDelta(
            $quantity,
            (float) $this->quantity(),
            0.0001,
            "Failed asserting that cart total quantity is [{$quantity}]."
        );
    }

    public function assertSubtotal(int $amount): void
    {
        Assert::assertSame(
            $amount,
            $this->subtotal(),
            "Failed asserting that cart subtotal is [{$amount}]."
        );
    }

    public function assertTotal(int $amount): void
    {
        Assert::assertSame(
            $amount,
            $this->total(),
            "Failed asserting that cart total is [{$amount}]."
        );
    }

    public function assertConditionApplied(string $conditionName): void
    {
        Assert::assertNotNull(
            $this->findCondition($conditionName),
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

    public function get(int|string $itemId): ?CartItem
    {
        return $this->items()->get($itemId);
    }

    public function has(int|string $itemId): bool
    {
        return $this->items()->has($itemId);
    }

    /**
     * Adding an id that is already in the cart adds to its quantity and replaces its other details.
     *
     * A Buyable brings its own id, name and price, so the second argument is the quantity: add($product, 2).
     *
     * @param  int|string|array|Buyable  $id  An id, a Buyable, one item as an array, or a list of items as arrays.
     * @param  int|null  $price  Unit price in minor units, such as 3000 for 30.00. Anything else is rejected.
     * @param  class-string|null  $associatedModel
     *
     * @throws InvalidItemException
     * @throws InvalidConditionException
     */
    public function add(
        string|int|array|Buyable $id,
        string|int|float|null $name = null,
        mixed $price = null,
        mixed $quantity = null,
        array $attributes = [],
        array|Condition $conditions = [],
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

        if ($id instanceof Buyable) {
            return $this->add(
                $id->cartItemId(),
                $id->cartItemName(),
                $id->cartItemPrice(),
                $quantity ?? $name ?? 1,
                $attributes,
                $conditions,
                $associatedModel ?? ($id instanceof Model ? $id::class : null),
            );
        }

        $item = new CartItem(
            $id,
            (string) ($name ?? ''),
            $this->toPrice($price),
            $this->toQuantity($quantity),
            new ItemAttributeCollection($attributes),
            $this->toConditions($conditions),
            $associatedModel ?: null,
        );

        $this->put($item);

        $this->currentItemId = $id;

        return $this;
    }

    private function put(CartItem $item): bool
    {
        if (! $existing = $this->get($item->id)) {
            return $this->addItem($item);
        }

        return $this->change($item->id, [
            'name' => $item->name,
            'price' => $item->price,
            'quantity' => $existing->quantity + $item->quantity,
            'attributes' => $item->attributes,
            'conditions' => $item->conditions,
            ...($item->associatedModel === null ? [] : ['associatedModel' => $item->associatedModel]),
        ]);
    }

    /**
     * Changes an item's name, price, attributes, conditions or associatedModel.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidItemException
     * @throws InvalidConditionException
     */
    public function update(int|string $id, array $data): bool
    {
        if (array_key_exists('quantity', $data)) {
            throw new InvalidItemException('Change a quantity with updateQuantity(), increment() or decrement().');
        }

        return $this->change($id, $data);
    }

    /**
     * Sets an item's quantity. A quantity of 0 removes the item.
     *
     * @throws InvalidItemException
     */
    public function updateQuantity(int|string $id, int|float $quantity): bool
    {
        if ($quantity == 0) {
            return $this->remove($id);
        }

        return $this->change($id, ['quantity' => $quantity]);
    }

    /**
     * @throws InvalidItemException
     */
    public function increment(int|string $id, int|float $by = 1): bool
    {
        if (! $item = $this->get($id)) {
            return false;
        }

        return $this->change($id, ['quantity' => $item->quantity + $this->toStep($by)]);
    }

    /**
     * Taking an item's whole quantity, or more, removes it.
     *
     * @throws InvalidItemException
     */
    public function decrement(int|string $id, int|float $by = 1): bool
    {
        if (! $item = $this->get($id)) {
            return false;
        }

        $quantity = $item->quantity - $this->toStep($by);

        if ($quantity < CartItem::MINIMUM_QUANTITY) {
            return $this->remove($id);
        }

        return $this->change($id, ['quantity' => $quantity]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function change(int|string $id, array $data): bool
    {
        if (! $item = $this->get($id)) {
            return false;
        }

        if (! $this->allows(new ItemUpdating($this, $item, $data))) {
            return false;
        }

        $changes = [];

        foreach ($data as $key => $value) {
            $changes[$key] = match ($key) {
                'name' => $value,
                'price' => $this->toPrice($value),
                'quantity' => $this->toQuantity($value),
                'attributes' => new ItemAttributeCollection($value),
                'conditions' => $this->toConditions($value),
                'associatedModel' => $value,
                default => throw new InvalidItemException("An item has no [{$key}] to update. Extra data belongs in its attributes."),
            };
        }

        $updated = $item->with($changes);

        $cart = $this->items();
        $cart->put($id, $updated);
        $this->save($cart);
        $this->events->dispatch(new ItemUpdated($this, $updated, $item));

        return true;
    }

    public function addItemCondition(int|string $itemId, Condition $condition): self
    {
        if ($item = $this->get($itemId)) {
            $this->change($itemId, ['conditions' => [...$item->conditions, $condition]]);
        }

        return $this;
    }

    public function remove(int|string $id): bool
    {
        $cart = $this->items();

        if (! $item = $cart->get($id)) {
            return false;
        }

        if (! $this->allows(new ItemRemoving($this, $item))) {
            return false;
        }

        $cart->forget($id);
        $this->save($cart);
        $this->events->dispatch(new ItemRemoved($this, $item));

        return true;
    }

    public function clear(): bool
    {
        if (! $this->allows(new CartClearing($this))) {
            return false;
        }

        $this->store('items', []);
        $this->store('conditions', []);
        $this->events->dispatch(new CartCleared($this));

        return true;
    }

    public function clearItems(): bool
    {
        if (! $this->allows(new CartClearing($this))) {
            return false;
        }

        $this->store('items', []);
        $this->events->dispatch(new CartCleared($this));

        return true;
    }

    /**
     * Adds a condition to the cart, replacing one with the same name. Without an order, it goes last.
     *
     * @param  Condition|list<Condition>  $condition
     */
    public function condition(array|Condition $condition): self
    {
        if (is_array($condition)) {
            foreach ($this->toConditions($condition) as $c) {
                $this->condition($c);
            }

            return $this;
        }

        $conditions = $this->conditions();

        if ($condition->order === 0) {
            $last = $conditions->max(fn (Condition $c) => $c->order) ?? 0;
            $condition = $condition->order(min($last, PHP_INT_MAX - 1) + 1);
        }

        $conditions->put($condition->name, $condition);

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

    /**
     * @return ConditionCollection<string, Condition>
     */
    public function conditions(): ConditionCollection
    {
        return (new ConditionCollection($this->stored('conditions')))
            ->map(fn ($condition) => $this->conditionFromStorage($condition))
            ->filter()
            ->sortBy(fn (Condition $c) => $c->order);
    }

    /**
     * The conditions the totals used: those whose minimum and maximum the cart meets.
     *
     * @return ConditionCollection<string, Condition>
     */
    public function activeConditions(): ConditionCollection
    {
        $applied = $this->calculate()['conditionValues'];

        return $this->conditions()->filter(fn (Condition $c) => array_key_exists($c->name, $applied));
    }

    public function findCondition(string $name): ?Condition
    {
        return $this->conditions()->get($name);
    }

    public function conditionsOfType(string $type): ConditionCollection
    {
        return $this->conditions()->filter(fn (Condition $c) => $c->type === $type);
    }

    public function removeConditionsOfType(string $type): void
    {
        $this->conditionsOfType($type)->each(fn ($c) => $this->removeCondition($c->name));
    }

    public function removeCondition(string $name): void
    {
        $this->saveConditions($this->conditions()->forget($name));
    }

    public function removeItemCondition(int|string $itemId, string $conditionName): bool
    {
        if (! $item = $this->get($itemId)) {
            return false;
        }

        return $this->update($itemId, [
            'conditions' => array_filter($item->conditions, fn (Condition $c) => $c->name !== $conditionName),
        ]);
    }

    public function clearItemConditions(int|string $itemId): bool
    {
        return $this->update($itemId, ['conditions' => []]);
    }

    public function clearConditions(): void
    {
        $this->store('conditions', []);
    }

    public function clearAllConditions(): void
    {
        $this->items()->each(fn (CartItem $item) => $this->clearItemConditions($item->id));
        $this->clearConditions();
    }

    public function subtotalWithoutConditions(): int
    {
        return Money::whole($this->items()->sum(fn (CartItem $item) => $item->subtotal()));
    }

    public function subtotal(): int
    {
        return $this->calculate()['subtotal'];
    }

    public function total(): int
    {
        return $this->calculate()['total'];
    }

    /**
     * The amount the condition added to or removed from the cart, or 0 when it did not apply.
     */
    public function conditionValue(string $conditionName): int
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

        $lineTotals = Money::whole($this->items()->sum(fn (CartItem $item) => $item->total()));

        $apply = function (ConditionTarget $target, int $amount) use (&$conditionValues): int {
            $conditions = $this->conditions()
                ->filter(fn (Condition $c) => $c->target === $target && $c->appliesToAmount($amount));

            foreach ($conditions as $condition) {
                $conditionValues[$condition->name] = $condition->amountFor($amount);
                $amount = $condition->apply($amount);
            }

            return $amount;
        };

        $subTotal = $apply(ConditionTarget::Subtotal, $lineTotals);
        $total = $apply(ConditionTarget::Total, $subTotal);

        return ['subtotal' => $subTotal, 'total' => $total, 'conditionValues' => $conditionValues];
    }

    /**
     * An amount in minor units as a string for display, such as "$30.00" for 3000.
     *
     * The currency and locale default to the cart.currency and cart.locale config values.
     */
    public function format(int $amount, ?string $currency = null, ?string $locale = null): string
    {
        $currency ??= config('cart.currency', 'USD');
        $locale ??= config('cart.locale') ?? app()->getLocale();

        if (self::$formatter !== null) {
            return (self::$formatter)($amount, $currency, $locale);
        }

        return Money::format($amount, $currency, $locale);
    }

    /**
     * Replaces how Cart::format() turns an amount into a string. Pass null to restore the default.
     *
     * @param  (Closure(int $amount, string $currency, string $locale): string)|null  $formatter
     */
    public static function formatUsing(?Closure $formatter): void
    {
        self::$formatter = $formatter;
    }

    public function quantity(): int|float
    {
        return $this->items()->sum(fn (CartItem $item) => $item->quantity);
    }

    /**
     * @return CartCollection<int|string, CartItem>
     */
    public function items(): CartCollection
    {
        return (new CartCollection($this->stored('items')))
            ->map(fn ($item) => CartItem::fromStorage($item))
            ->filter();
    }

    public function isEmpty(): bool
    {
        return $this->items()->isEmpty();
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
    private function toStep(int|float $by): int|float
    {
        if ($by <= 0) {
            throw new InvalidItemException('The amount to change a quantity by must be more than 0.');
        }

        return $by;
    }

    /**
     * @return list<Condition>
     */
    private function toConditions(mixed $conditions): array
    {
        $conditions = $conditions instanceof Condition ? [$conditions] : $conditions;

        if (! is_array($conditions) || array_any($conditions, fn ($c) => ! $c instanceof Condition)) {
            throw new InvalidConditionException('Conditions must be Condition objects.');
        }

        return array_values($conditions);
    }

    protected function addItem(CartItem $item): bool
    {
        if (! $this->allows(new ItemAdding($this, $item))) {
            return false;
        }

        $cart = $this->items();
        $cart->put($item->id, $item);
        $this->save($cart);
        $this->events->dispatch(new ItemAdded($this, $item));

        return true;
    }

    protected function save(CartCollection $cart): void
    {
        $this->store('items', $this->serializeItems($cart));
    }

    private function conditionFromStorage(mixed $data): ?Condition
    {
        if (! is_array($data)) {
            return null;
        }

        try {
            return Condition::fromArray($data);
        } catch (InvalidConditionException) {
            return null;
        }
    }

    protected function saveConditions(ConditionCollection $conditions): void
    {
        $this->store('conditions', $this->serializeConditions($conditions));
    }

    private function serializeItems(CartCollection $cart): array
    {
        return $cart->map(fn (CartItem $item) => $item->toArray())->all();
    }

    private function serializeConditions(ConditionCollection $conditions): array
    {
        return $conditions->map(fn (Condition $c) => $c->toArray())->all();
    }

    /**
     * @return array<int|string, mixed>
     */
    private function stored(string $part): array
    {
        $stored = $this->driver->get($this->key())[$this->instanceName][$part] ?? [];

        return is_array($stored) ? $stored : [];
    }

    /**
     * Empty carts are not kept, so a key with nothing in it leaves nothing behind in storage.
     *
     * @param  array<int|string, mixed>  $value
     */
    private function store(string $part, array $value): void
    {
        $key = $this->key();

        $carts = array_filter($this->driver->get($key), is_array(...));
        $carts[$this->instanceName][$part] = $value;
        $carts = array_filter(array_map(fn (array $cart) => array_filter($cart), $carts));

        if ($carts === []) {
            $this->driver->forget($key);

            return;
        }

        $this->driver->put($key, $carts);
    }

    /**
     * A listener stops the change by returning false.
     */
    private function allows(object $event): bool
    {
        return $this->events->until($event) !== false;
    }
}
