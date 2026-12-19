# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

Version 4.0, in development on the `4.x` branch. See [UPGRADE.md](UPGRADE.md).

### Changed

- **Breaking:** every amount is an integer in minor units, such as cents. Prices, fixed condition values, `minimum` and `maximum` are integers, and totals are returned as integers
- **Breaking:** a percentage is rounded half away from zero when each condition is applied, not once at the end
- **Breaking:** an item with a float, string or missing price is rejected with `InvalidItemException`
- **Breaking:** requires PHP 8.4 and Laravel 12 or 13

- **Breaking:** carts saved by 3.x are not read, because their amounts are floats
- **Breaking:** `Cart::update()` rejects a quantity below 0.1 and an item condition that is not valid
- A whole quantity is stored as an integer

- **Breaking:** cart items are typed, read-only `CartItem` objects. `ItemCollection`, array access on items and `Cart::removeInvalidItems()` are gone
- **Breaking:** `Cart::update()` rejects a field an item does not have

- **Breaking:** `CartCondition` is `Condition`: immutable, with typed read-only properties, built with `Condition::percentage()` or `Condition::fixed()` and chained methods such as `->onTotal()` and `->minimum()`. `Condition::fromArray()` reads the array shape `new CartCondition([...])` took
- **Breaking:** the `get` prefixes are gone from `Cart` and `CartItem`: `Cart::items()`, `subtotal()`, `total()`, `quantity()`, `conditions()`, `findCondition()`, `conditionValue()`, and `$item->subtotal()`, `unitPrice()` and `total()`. The full list is in UPGRADE.md
- **Breaking:** `Cart::getConditions()` with its two boolean arguments is split into `Cart::conditions()` and `Cart::activeConditions()`
- **Breaking:** the facade class is `Facades\Cart`, renamed from `Facades\CartFacade`. The `Cart` alias is unchanged
- **Breaking:** `Cart::condition()`, `Cart::add()` and `Cart::update()` only accept `Condition` objects, and a condition target other than `subtotal` or `total` is rejected

- **Breaking:** the `LaravelCart.*` string events are classes in `Wearepixel\Cart\Events`, such as `ItemAdded` and `CartCleared`, carrying the cart and the `CartItem`. The remove events carry the item, not its id
- **Breaking:** `Cart::remove()` returns `false` for an id that is not in the cart

- **Breaking:** `Cart::update()` no longer takes a `quantity`. Use `Cart::updateQuantity()`, `increment()` or `decrement()`. Taking an item's whole quantity removes it
- **Breaking:** `Coupon`, `TaxRule` and `ShippingRate` classes return a `Condition` from `condition()` in place of the `$value`, `$target`, `$minimum` and `$maximum` properties. `Coupon::getCode()` is `Coupon::code()`
- **Breaking:** a `ShippingRate` applies to the subtotal unless its condition says `->onTotal()`

- **Breaking:** storage drivers keep a cart under a key in one record, and the `CartDriver` contract is `get()`, `put()` and `forget()`. Custom drivers need rewriting, and carts stored by 3.x are not read
- **Breaking:** the database driver uses the `stored_carts` table and `StoredCart` model the package ships. Publish the migration with `--tag=cart-migrations`. The `storage` config block is gone
- **Breaking:** `Cart::getSessionKey()`, `getInstanceName()` and `getDriver()` are `Cart::key()`, `instanceName()` and `driver()`, and the `Cart` constructor takes the key
- **Breaking:** `Cart::clear()` leaves the visitor's other named carts
- The cart and its manager are scoped services, so Laravel Octane and queue workers do not carry one request's cart into the next

### Added

- `ConditionTarget` enum
- Named carts: `Cart::instance('wishlist')`
- Carts kept by user: with `'user_carts' => true` a logged-in user's cart is stored under their user id and follows them between devices, and the guest cart is merged into it at login
- `Cart::merge()`, `Cart::absorb()`, `Cart::forKey()`, `Cart::instances()` and `Cart::resolveKeyUsing()`
- `cart:prune` deletes database carts not changed for `prune_after_days`
- `Buyable` contract: `Cart::add($product, 2)` takes the id, name and price from the product, and associates an Eloquent model with its item
- `Cart::format()` turns an amount into a string in the currency and locale set by the new `currency` and `locale` config keys, and `Cart::formatUsing()` replaces the formatter
- `Cart::updateQuantity()`, `increment()` and `decrement()`, with `cartUpdateQuantity()`, `cartIncrement()` and `cartDecrement()` on the `HasCart` trait

### Removed

- **Breaking:** `CartCondition::setValue()`, `setOrder()` and `getCalculatedValue()` with no argument
- **Breaking:** the `Validators` classes
- **Breaking:** the `format_numbers`, `decimals` and `round_mode` config keys and the `$formatted` argument of the amount methods
- **Breaking:** `Cart::setConfig()` and the config argument of the `Cart` constructor
- **Breaking:** the `LaravelCart.Created` event
- **Breaking:** `Cart::setSessionKey()`. Use `user_carts`, `Cart::forKey()` or `Cart::resolveKeyUsing()`

### Fixed

- An item's total with a condition limited by `forFirst()` no longer takes longer the larger the quantity
- An amount too large to hold exactly throws `AmountTooLargeException`, and an item whose price times quantity is too large is rejected with `InvalidItemException`. Both surfaced as a `TypeError`
- `Cart::conditionValue()` (was `getCalculatedValueForCondition()`) returns the amount the condition changed the cart by. It ignored item conditions, `minimum`, `maximum` and the condition's target
- `Cart::activeConditions()` (was `getConditions(active: true)`) returns the conditions the totals used
- A condition with `applies_to` charges for the part of a unit left over in a fractional quantity

## [3.1.0] - 2026-12-19

### Changed

- The cart is keyed by a random value kept in the session instead of the session id. `Cart::getSessionKey()`, the `session_key` in cart events and the database driver's id column now hold that value. Carts saved by earlier versions are moved to it when next loaded

### Fixed

- `getSubTotal()`, `getSubTotalWithoutConditions()`, `getPriceWithConditions()` and `getPriceSumWithConditions()` no longer round when `format_numbers` is off
- `getCalculatedValueForCondition()` returns the right amount for a condition that follows a tax or fee
- The cart is kept when Laravel issues a new session id, such as at login
- `Cart::add()` throws `InvalidItemException` for an item with no quantity instead of silently dropping it

### Security

- Updated locked development dependencies to clear 52 advisories. Nothing changes for installs of the package

## [3.0.0] - 2026-06-13

### Added

- **Storage driver system** (`CartDriver` interface, `CartManager`, `SessionDriver`, `DatabaseDriver`, `RedisDriver`, `NullDriver`, `MultiDriver`)
- **`Cart::fake()`** - swaps the active driver for a `NullDriver` and returns a `CartFactory` for fluent test state seeding
- **Assertion methods** on `Cart`: `assertContains()`, `assertCount()`, `assertTotalQuantity()`, `assertSubTotal()`, `assertTotal()`, `assertConditionApplied()`, `assertEmpty()`, `assertNotEmpty()`
- **`CartFactory`** - fluent builder for seeding test cart state (`withItems()`, `withCondition()`, `withCoupon()`)
- **`Coupon` abstract class** - extend to create first-class coupon objects that convert to `CartCondition`
- **`TaxRule` abstract class** - extend to create first-class tax rules that convert to `CartCondition`
- **`ShippingRate` abstract class** - extend to create first-class shipping rates that convert to `CartCondition`
- **`Cart::coupon()`**, **`Cart::tax()`**, **`Cart::shipping()`** - accept first-class objects or raw `CartCondition`
- **`HasCart` trait** - Livewire-aware trait with reactive `$cartItems`, `$cartTotal`, `$cartSubTotal`, `$cartCount` and proxy methods
- **`ShareCartWithInertia`** - static class for sharing cart state via `HandleInertiaRequests::share()`
- **`cart:install`** Artisan command - publishes config and scaffolds `app/Cart/` directory structure
- **`cart:make:coupon`** Artisan command - generates a `Coupon` subclass stub
- **`cart:make:tax`** Artisan command - generates a `TaxRule` subclass stub
- **`cart:make:shipping`** Artisan command - generates a `ShippingRate` subclass stub
- **`cart:make:driver`** Artisan command - generates a `CartDriver` implementation stub
- **`cart:debug`** Artisan command - dumps current cart state (non-production only)
- Laravel 13 support

### Changed

- `Cart` constructor now accepts a `CartDriver` instance instead of raw session/database storage
- Config publish tag renamed from `config` to `cart-config`

### Removed

- `Wearepixel\Cart\CartSession` - replaced by the driver system

## [2.1.1] - 2026-05-27

### Fixed

- PHP 8.4 deprecation warnings from Mockery implicit-nullable parameters in test bootstrap
- Upgraded CI runners from deprecated `ubuntu-20.04` to `ubuntu-latest`

### Changed

- `pestphp/pest` upgraded from `^3.0` to `^4.7`

## [2.1.0] - 2024-01-01

### Added

- Laravel 12 support

## [2.0.0] - 2023-01-01

### Added

- Initial v2 release
