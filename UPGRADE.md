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

Cart::getSubTotal(); // 20198
```

What to change:

- **Prices.** Pass integers to `Cart::add()` and `Cart::update()`. A float, a string or a missing price throws `InvalidItemException`, so a price that was not converted fails loudly instead of being read as cents.
- **Fixed condition values.** `'-5'` meant 5.00 off and now means 0.05 off. Write `'-500'`. A decimal such as `'-5.00'` throws `InvalidConditionException`. Percentages are unchanged, with up to four decimal places.
- **Condition `minimum` and `maximum`.** Integers in minor units.
- **Coupon, tax rule and shipping rate classes.** `$minimum` and `$maximum` are typed `?int`, and a fixed `$value` is in minor units.
- **Displaying amounts.** Format when you display, for example `Number::currency($total / 100, 'AUD')`.
- **Livewire.** `$cartTotal` and `$cartSubTotal` on the `HasCart` trait are integers.
- **Test assertions.** `assertSubTotal()` and `assertTotal()` take integers and compare exactly.

### Cart items are typed objects

`Cart::get()` and `Cart::getContent()` return `CartItem` objects. In 3.x an item was a collection read through array access and magic properties.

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
$item->conditions; // always a list of CartCondition
```

What to change:

- **Array access and collection methods.** `$item['price']`, `$item->get('price')` and `$item->has('price')` are gone. Read the property. `$item->toArray()` still works.
- **Items are read-only.** Change one with `Cart::update()`. Assigning to a property throws.
- **`Cart::update()` only takes item fields:** `name`, `price`, `quantity`, `attributes`, `conditions` and `associatedModel`. Any other key throws `InvalidItemException`. Extra data belongs in `attributes`.
- **`$item->conditions` is always a list.** A single condition is wrapped in one.
- **`Cart::removeInvalidItems()` is removed.** Stored data that is not a valid item is left out when the cart loads.
- **Events.** The `LaravelCart.Adding` and `LaravelCart.Added` listeners receive the `CartItem` where they received an array.
- **`ItemCollection` is removed.** Type hints become `CartItem`.

### Rounding

A percentage is rounded to a whole minor unit when it is applied, half away from zero. Each condition therefore has a whole amount, and those amounts add up to the total.

With several percentage conditions a total can differ by a minor unit from 3.x, which rounded once at the end. A 137.24 cart with a 10% tax and then a 1.99% surcharge was 153.97 and is now 153.96: 137.24 + 13.72 + 3.00.

### Removed

- The `format_numbers`, `decimals` and `round_mode` config keys, and the `LARAVEL_CART_FORMAT_VALUES`, `LARAVEL_CART_DECIMALS` and `LARAVEL_CART_ROUND_MODE` environment variables. Delete them from `config/cart.php`.
- The `$formatted` argument of `getSubTotal()`, `getSubTotalWithoutConditions()`, `getPriceWithConditions()` and `getPriceSumWithConditions()`.
- `Cart::setConfig()`, and the config argument of the `Cart` constructor: `new Cart($driver, $events, 'cart')`.

### Carts saved by 3.x

Carts saved by 3.x hold float amounts, so 4.0 does not read them. Every visitor starts with an empty cart after the upgrade, and the old session data and database rows are left where they are for you to delete.

This does not cover carts you key yourself with `Cart::setSessionKey()`, for example by user id. Clear those before upgrading, or convert them: for a currency with two decimal places, multiply each stored price and fixed condition value by 100. Left alone, a stored item with a float price is dropped when the cart loads, a fixed condition value such as `-5` is read as 0.05 off, and one such as `-5.50` throws `InvalidConditionException`.

### Quantities

- A quantity below 0.1 throws `InvalidItemException` from `Cart::update()` as well as `Cart::add()`. In 3.x, `update()` accepted zero and negative quantities, which gave negative totals.
- A whole quantity is stored as an integer. In 3.x, updating a quantity turned it into a float.

### Item conditions

- A percentage on an item is applied to the unit price and rounded, then multiplied by the quantity, so the discounted unit price times the quantity is always the line total. For very small prices this differs from 3.x: a 0.05 item at 10% off, quantity 100, is 4.00 rather than 4.50.
- Item conditions are validated when they are set through `Cart::update()`, and are stored as a list. After `removeItemCondition()` the remaining conditions are reindexed from 0.
- A condition with `applies_to` now charges for the part of a unit left over in a fractional quantity. In 3.x that part was free.
- `getConditions(active: true)` returns the conditions the totals actually used.

### `getCalculatedValueForCondition()`

It now returns the amount the condition actually changed the cart by. In 3.x it could disagree with the totals: it ignored item conditions, `minimum` and `maximum`, and whether the condition targeted the subtotal or the total. A condition that does not apply returns 0, and a discount larger than the amount returns only what it removed.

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
