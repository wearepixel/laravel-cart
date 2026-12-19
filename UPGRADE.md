# Upgrade Guide

## v3.x to v4.0

Version 4 is in development on the `4.x` branch. This section grows as changes land.

### Requirements

PHP 8.4 or later and Laravel 12 or 13. Laravel 11 and PHP 8.3 stay on 3.x.

### Amounts are integers in minor units

Every amount the cart takes or returns is now an integer in the currency's minor unit, such as cents. There are no floats and no rounding settings.

**Before:**

```php
Cart::add(455, 'Sample Item', 100.99, 2);

Cart::getSubTotal(); // 201.98
```

**After:**

```php
Cart::add(455, 'Sample Item', 10099, 2);

Cart::subtotal(); // 20198
```

What to change:

- **Prices.** Pass integers to `Cart::add()` and `Cart::update()`. A float, a string or a missing price throws `InvalidItemException`, so a price that was not converted fails loudly instead of being read as cents.
- **Fixed condition values.** `'-5'` meant 5.00 off and now means 0.05 off. Write `Condition::fixed('Gift card', -500)`. A decimal such as `'-5.00'` throws `InvalidConditionException`. Percentages are unchanged, with up to four decimal places.
- **Condition `minimum` and `maximum`.** Integers in minor units.
- **Coupon, tax rule and shipping rate classes.** They return a `Condition`, with amounts in minor units. See [Coupon, tax rule and shipping rate classes](#coupon-tax-rule-and-shipping-rate-classes).
- **Displaying amounts.** Format when you display: `Cart::format($total)`. Set the `currency` and `locale` in `config/cart.php`, or pass them: `Cart::format($total, 'AUD', 'en_AU')`. `Cart::formatUsing()` replaces the formatter.
- **Livewire.** `$cartTotal` and `$cartSubtotal` (renamed from `$cartSubTotal`) on the `HasCart` trait are integers.
- **Test assertions.** `assertSubtotal()` (renamed from `assertSubTotal()`) and `assertTotal()` take integers and compare exactly.

### Cart items are typed objects

`Cart::get()` and `Cart::items()` return `CartItem` objects. In 3.x an item was a collection read through array access and magic properties.

**Before:**

```php
$item = Cart::get(455);

$item['price'];
$item->get('quantity');
$item['conditions']; // a CartCondition or an array of them
```

**After:**

```php
$item = Cart::get(455);

$item->price;      // int
$item->quantity;   // int|float
$item->conditions; // always a list of Condition
```

What to change:

- **Array access and collection methods.** `$item['price']`, `$item->get('price')` and `$item->has('price')` are gone. Read the property. `$item->toArray()` still works.
- **Items are read-only.** Change one with `Cart::update()`. Assigning to a property throws.
- **`Cart::update()` only takes item fields:** `name`, `price`, `attributes`, `conditions` and `associatedModel`. Any other key throws `InvalidItemException`. Extra data belongs in `attributes`.
- **`$item->conditions` is always a list.** A single condition is wrapped in one.
- **`Cart::removeInvalidItems()` is removed.** Stored data that is not a valid item is left out when the cart loads.
- **`ItemCollection` is removed.** Type hints become `CartItem`.

### Conditions are built with named constructors

`CartCondition` is now `Condition`. It is built with `Condition::percentage()` or `Condition::fixed()` and is immutable: each method returns a new condition.

**Before:**

```php
use Wearepixel\Cart\CartCondition;

$sale = new CartCondition([
    'name' => 'Summer Sale',
    'type' => 'sale',
    'target' => 'total',
    'value' => '-10%',
    'order' => 2,
    'minimum' => 50.00,
]);

$sale->getName();
$sale->getValue();
```

**After:**

```php
use Wearepixel\Cart\Condition;

$sale = Condition::percentage('Summer Sale', -10)
    ->type('sale')
    ->onTotal()
    ->order(2)
    ->minimum(5000);

$sale->name;
$sale->value; // "-10%"
```

| 3.x array key or method | 4.0 |
|---|---|
| `'value' => '-10%'` | `Condition::percentage($name, -10)` |
| `'value' => '-5'` (5.00 off) | `Condition::fixed($name, -500)` |
| `'type' => 'sale'` | `->type('sale')` |
| `'target' => 'total'` | `->onTotal()`. The subtotal is the default; `->onSubtotal()` says so explicitly |
| `'order' => 2` | `->order(2)` |
| `'minimum'`, `'maximum'` | `->minimum(5000)`, `->maximum(90000)` |
| `'applies_to' => 1` | `->forFirst(1)` |
| `'attributes' => [...]` | `->attributes([...])` |
| `getName()`, `getType()`, `getValue()`, `getOrder()`, `getMinimum()`, `getMaximum()`, `getAttributes()` | the `name`, `type`, `value`, `order`, `minimum`, `maximum` and `attributes` properties |
| `getTarget()` | `target`, a `ConditionTarget` enum. `->target->value` is the string |
| `getAppliesToQuantity()` | `appliesTo` |
| `applyCondition($amount)` | `apply($amount)` |
| `getCalculatedValue($amount)` | `amountFor($amount)` |

What to change:

- **`new CartCondition([...])` is gone.** Use the named constructors. For conditions kept in config or a database, `Condition::fromArray()` reads the same keys as before, and `toArray()` writes them.
- **Only `Condition` objects are accepted** by `Cart::condition()`, `Cart::add()` and `Cart::update()`. In 3.x an item could be given condition data as an array.
- **A target is `subtotal` or `total`.** Any other string throws `InvalidConditionException`. An item condition needs no target.
- **`setValue()` and `setOrder()` are removed.** Build a new condition and add it again; a condition with the same name replaces the old one.
- **`getCalculatedValue()` with no argument is removed.** A condition no longer remembers the last amount it was applied to. Use `amountFor($amount)`, or `Cart::conditionValue($name)` for a condition on the cart.
- **`value` is always a string with no plus sign.** `'+1000'` and `1000` are both read back as `'1000'`.
- **`CartConditionCollection` is `ConditionCollection`**, and the `CartConditionable` contract is `Conditionable`.
- **The validator classes are removed:** `Validators\Validator`, `CartItemValidator` and `CartConditionValidator`.

### Renamed methods

The `get` prefixes are gone. Search and replace covers each of these.

| 3.x | 4.0 |
|---|---|
| `Cart::getContent()` | `Cart::items()` |
| `Cart::getSubTotal()` | `Cart::subtotal()` |
| `Cart::getSubTotalWithoutConditions()` | `Cart::subtotalWithoutConditions()` |
| `Cart::getTotal()` | `Cart::total()` |
| `Cart::getTotalQuantity()` | `Cart::quantity()` |
| `Cart::getConditions()` | `Cart::conditions()` |
| `Cart::getConditions(active: true)` | `Cart::activeConditions()` |
| `Cart::getConditions(array: true)` | `Cart::conditions()->toArray()` |
| `Cart::getCondition($name)` | `Cart::findCondition($name)` |
| `Cart::getConditionsByType($type)` | `Cart::conditionsOfType($type)` |
| `Cart::removeConditionsByType($type)` | `Cart::removeConditionsOfType($type)` |
| `Cart::removeCartCondition($name)` | `Cart::removeCondition($name)` |
| `Cart::clearCartConditions()` | `Cart::clearConditions()` |
| `Cart::getCalculatedValueForCondition($name)` | `Cart::conditionValue($name)` |
| `Cart::assertSubTotal()` | `Cart::assertSubtotal()` |
| `$item->getPriceSum()` | `$item->subtotal()` |
| `$item->getPriceWithConditions()` | `$item->unitPrice()` |
| `$item->getPriceSumWithConditions()` | `$item->total()` |
| `$item->getConditions()` | `$item->conditions` |
| `$cartSubTotal` on `HasCart` | `$cartSubtotal` |

The facade class is `Wearepixel\Cart\Facades\Cart`, renamed from `CartFacade`. The `Cart` alias is unchanged, so `use Cart;` keeps working; change any `use Wearepixel\Cart\Facades\CartFacade;`.

### Events are classes

The `LaravelCart.*` string events are replaced by classes in `Wearepixel\Cart\Events`. Each carries the cart, and the item events carry the `CartItem`.

**Before:**

```php
Event::listen('LaravelCart.Added', function (array $eventData, Cart $cart) {
    $price = $eventData['item']['price'];
    $key = $eventData['session_key'];
});
```

**After:**

```php
use Wearepixel\Cart\Events\ItemAdded;

Event::listen(function (ItemAdded $event) {
    $price = $event->item->price;
    $key = $event->cart->key();
});
```

| 3.x | 4.0 | Carries |
|---|---|---|
| `LaravelCart.Adding` | `ItemAdding` | `cart`, `item` |
| `LaravelCart.Added` | `ItemAdded` | `cart`, `item` |
| `LaravelCart.Updating` | `ItemUpdating` | `cart`, `item` (before the update), `changes` |
| `LaravelCart.Updated` | `ItemUpdated` | `cart`, `item`, `original` |
| `LaravelCart.Removing` | `ItemRemoving` | `cart`, `item` |
| `LaravelCart.Removed` | `ItemRemoved` | `cart`, `item` |
| `LaravelCart.Clearing` | `CartClearing` | `cart` |
| `LaravelCart.Cleared` | `CartCleared` | `cart` |
| `LaravelCart.Created` | removed | |

What to change:

- **Listeners.** Type-hint the event class. A listener for `ItemAdding`, `ItemUpdating`, `ItemRemoving` or `CartClearing` still stops the change by returning `false`.
- **`session_key`, `session_driver` and `session_model`** are no longer passed. Read them from `$event->cart`.
- **The remove events carry the item,** where they carried its id. `Cart::remove()` returns `false` and dispatches nothing for an id that is not in the cart.
- **`LaravelCart.Created` is removed.** It was dispatched every time the cart was resolved, not when a visitor started one.

### Rounding

A percentage is rounded to a whole minor unit when it is applied, half away from zero. Each condition therefore has a whole amount, and those amounts add up to the total.

With several percentage conditions a total can differ by a minor unit from 3.x, which rounded once at the end. A 137.24 cart with a 10% tax and then a 1.99% surcharge was 153.97 and is now 153.96: 137.24 + 13.72 + 3.00.

### Removed

- The `format_numbers`, `decimals` and `round_mode` config keys, and the `LARAVEL_CART_FORMAT_VALUES`, `LARAVEL_CART_DECIMALS` and `LARAVEL_CART_ROUND_MODE` environment variables. Delete them from `config/cart.php`.
- The `$formatted` argument of the amount methods.
- `Cart::setConfig()`, and the config argument of the `Cart` constructor.

### Storage

Every driver now stores a cart under a key in one record, and 4.0 does not read what 3.x stored. Every visitor starts with an empty cart after the upgrade, and the old session data and database rows are left where they are for you to delete.

**The database driver uses a table the package ships.** In 3.x you made the table and model and named its columns in `config/cart.php`.

```bash
php artisan vendor:publish --tag=cart-migrations
php artisan migrate
```

Delete the `storage` block from `config/cart.php`. The model is `Wearepixel\Cart\Models\StoredCart`, on the `stored_carts` table. To use your own, set `drivers.database.model` to a model with a unique `key` column and a `content` column cast to an array.

`php artisan cart:prune` deletes database carts that have not changed for `prune_after_days` (30). Schedule it daily.

**`Cart::setSessionKey()` is removed.** It moved the visitor's cart to another key. What replaces it depends on why you called it:

| In 3.x you called it to | In 4.0 |
|---|---|
| Keep a logged-in user's cart between devices | Set `'user_carts' => true` in `config/cart.php` with the database or redis driver. The guest cart is merged into the user's at login |
| Work with some other cart, such as one for an order | `Cart::forKey("order-{$id}")`, which returns that cart and leaves the visitor's alone |
| Key every visitor's cart your own way | `Cart::resolveKeyUsing(fn ($app) => ...)` in a service provider |

**Renamed:**

| 3.x | 4.0 |
|---|---|
| `Cart::getSessionKey()` | `Cart::key()` |
| `Cart::getInstanceName()` | `Cart::instanceName()` |
| `Cart::getDriver()` | `Cart::driver()` |
| `new Cart($driver, $events, 'cart', $config)` | `new Cart($driver, $events, $key)` |

**Custom drivers** implement three methods where they implemented ten. A driver no longer holds a session key; it is given the key on each call.

```php
interface CartDriver
{
    public function get(string $key): array;

    public function put(string $key, array $carts): void;

    public function forget(string $key): void;
}
```

The closure given to `Cart::extend()` receives the application: `Cart::extend('custom', fn ($app) => new CustomDriver)`.

What else changes:

- **`Cart::clear()` removes the cart's items and conditions** and leaves the visitor's other named carts. A cart with nothing in it leaves no session entry, Redis key or database row behind.
- **The cart and its drivers are bound as scoped services,** so Laravel Octane and queue workers build them again for each request or job.

### Named carts

`Cart::instance('wishlist')` is a second cart for the same visitor, with its own items and conditions. In 3.x a second cart meant constructing a `Cart` with its own driver.

```php
Cart::instance('wishlist')->add($product);
Cart::instance('wishlist')->items();
```

### Quantities

`Cart::update()` no longer takes a `quantity`. In 3.x a bare number was added to the current quantity, a signed string such as `'-1'` took from it, and an array set it. Each of those is now its own method.

| 3.x | 4.0 |
|---|---|
| `Cart::update($id, ['quantity' => 2])` | `Cart::increment($id, 2)` |
| `Cart::update($id, ['quantity' => -1])` | `Cart::decrement($id)` |
| `Cart::update($id, ['quantity' => ['relative' => false, 'value' => 5]])` | `Cart::updateQuantity($id, 5)` |

What to change:

- **`Cart::update()` with a `quantity` throws `InvalidItemException`,** so a call that was not converted fails instead of setting a quantity it used to add.
- **Taking an item's whole quantity removes it.** `Cart::decrement()` past zero, and `Cart::updateQuantity($id, 0)`, remove the item. In 3.x a decrement that would reach zero was ignored.
- **A quantity below 0.1 throws `InvalidItemException`.** In 3.x, `update()` accepted negative quantities, which gave negative totals.
- **A whole quantity is stored as an integer.** In 3.x, updating a quantity turned it into a float.
- **Livewire.** `HasCart` gains `cartUpdateQuantity()`, `cartIncrement()` and `cartDecrement()`.

### Coupon, tax rule and shipping rate classes

A class that extends `Coupon`, `TaxRule` or `ShippingRate` returns its `Condition` from a `condition()` method. The `$code`, `$name`, `$value`, `$target`, `$minimum` and `$maximum` properties are gone.

**Before:**

```php
class TenDollarsOff extends Coupon
{
    protected string $code = 'TENOFF';
    protected string $value = '-10';
    protected string $target = 'total';
    protected ?float $minimum = 50.00;

    public function isValid(): bool
    {
        return true;
    }
}
```

**After:**

```php
class TenDollarsOff extends Coupon
{
    protected function condition(): Condition
    {
        return Condition::fixed('TENOFF', -1000)->onTotal()->minimum(5000);
    }

    public function isValid(): bool
    {
        return true;
    }
}
```

What to change:

- **A shipping rate applied to the total by default.** It now applies to the subtotal unless its condition says `->onTotal()`, like every other condition.
- **The type is set for you:** `coupon`, `tax` or `shipping`, as before.
- **`Coupon::getCode()` is `Coupon::code()`.**

### Item conditions

- A percentage on an item is applied to the unit price and rounded, then multiplied by the quantity, so the discounted unit price times the quantity is always the line total. For very small prices this differs from 3.x: a 0.05 item at 10% off, quantity 100, is 4.00 rather than 4.50.
- Item conditions must be `Condition` objects, on `Cart::add()` and `Cart::update()` alike, and are stored as a list. After `removeItemCondition()` the remaining conditions are reindexed from 0.
- A condition with `applies_to` now charges for the part of a unit left over in a fractional quantity. In 3.x that part was free.

### `Cart::conditionValue()`

`getCalculatedValueForCondition()` is now `Cart::conditionValue()`, and returns the amount the condition actually changed the cart by. In 3.x it could disagree with the totals: it ignored item conditions, `minimum` and `maximum`, and whether the condition targeted the subtotal or the total. A condition that does not apply returns 0, and a discount larger than the amount returns only what it removed.

## v2.x to v3.0

### Breaking changes

#### Constructor signature

`Cart` no longer accepts a raw session/database storage object as its first constructor argument. It now requires a `CartDriver` instance. If you were resolving `Cart` directly (not via the service container), update your instantiation:

**Before:**

```php
new Cart($sessionStorage, $events, 'cart', $sessionKey, $config);
```

**After:**

```php
use Wearepixel\Cart\Drivers\SessionDriver;

new Cart(new SessionDriver($session, $sessionKey), $events, 'cart', $config);
```

Applications that use the service container (the normal case) are unaffected - `CartServiceProvider` handles this automatically.

#### Publish tag renamed

The config publish tag changed from `config` to `cart-config` to avoid conflicts with other packages:

**Before:**

```bash
php artisan vendor:publish --provider="Wearepixel\Cart\CartServiceProvider" --tag=config
```

**After:**

```bash
php artisan vendor:publish --provider="Wearepixel\Cart\CartServiceProvider" --tag=cart-config
# or simply:
php artisan cart:install
```

#### CartSession removed

`Wearepixel\Cart\CartSession` has been removed. It is replaced by the driver system. If you extended or referenced `CartSession` directly, switch to the appropriate driver (`SessionDriver`, `DatabaseDriver`, etc.).

### Non-breaking additions

The following are additive and require no changes to existing code:

- **Storage drivers:** `SessionDriver`, `DatabaseDriver`, `RedisDriver`, `NullDriver`, `MultiDriver` - configure via `config/cart.php`
- **CartManager:** resolves drivers by name, accessible via `app('cart.manager')`
- **First-class objects:** `Coupon`, `TaxRule`, `ShippingRate` abstract base classes - optional, existing raw `CartCondition` usage continues to work
- **Cart::fake():** returns a `CartFactory` backed by an in-memory `NullDriver` for testing
- **Assertion methods:** `Cart::assertContains()`, `assertCount()`, `assertTotal()`, etc.
- **HasCart trait:** Livewire reactive cart state
- **ShareCartWithInertia:** static class for Inertia middleware integration
- **Artisan generators:** `cart:install`, `cart:make:coupon`, `cart:make:tax`, `cart:make:shipping`, `cart:make:driver`, `cart:debug`

---

### Recommended v3 patterns

v3 is fully backwards compatible - your existing code will continue to work unchanged. The following patterns are recommended for new code and worth migrating to when you touch existing cart logic.

#### 1. Publish the updated config

Run the installer to get the new `driver` key and storage configuration in your `config/cart.php`:

```bash
php artisan cart:install
```

The default driver is `session`, so behaviour is identical to v2 unless you change it.

#### 2. Replace raw CartCondition arrays with first-class objects

Generate typed classes with Artisan instead of constructing arrays inline:

```bash
php artisan cart:make:coupon TenPercentOff
php artisan cart:make:tax GstTaxRule
php artisan cart:make:shipping FlatRateShipping
```

**Before:**

```php
$condition = new CartCondition([
    'name'   => 'SAVE10',
    'type'   => 'coupon',
    'target' => 'subtotal',
    'value'  => '-10%',
]);

Cart::condition($condition);
```

**After:**

```php
// app/Cart/Coupons/TenPercentOff.php
class TenPercentOff extends Coupon
{
    protected string $code = 'SAVE10';
    protected string $value = '-10%';
    protected string $target = 'subtotal';

    public function isValid(): bool
    {
        return true;
    }
}

Cart::coupon(new TenPercentOff);
Cart::tax(new GstTaxRule);
Cart::shipping(new FlatRateShipping);
```

The same pattern applies to `TaxRule` (implement `isApplicable()`) and `ShippingRate` (implement `isApplicable()`).

#### 3. Use Cart::fake() in tests instead of mocking

**Before:**

```php
// Mocking the session or binding a fake driver manually
$this->mock(CartDriver::class, function ($mock) {
    $mock->shouldReceive(...);
});
```

**After:**

```php
$factory = app('cart')->fake();

$factory->withItems(3)->withCondition(new GstTaxRule);

$cart = app('cart');
$cart->assertCount(3);
$cart->assertConditionApplied('GST');
$cart->assertTotal(33.00);
```

`Cart::fake()` swaps the driver to an in-memory `NullDriver` for the duration of the test - no session, database, or Redis needed.

#### 4. Switch to a persistent driver (optional)

If you want cart state to survive beyond a session, update `config/cart.php`:

```php
'driver' => 'database', // or 'redis'
```

For the database driver, publish and run the migration:

```bash
php artisan cart:install
php artisan migrate
```

See the [Storage Drivers](README.md#storage-drivers) section of the README for full configuration options.
