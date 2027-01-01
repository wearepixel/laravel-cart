# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

## [3.1.1] - 2027-01-01

### Security

- Updated `egulias/email-validator`, `league/commonmark`, `nesbot/carbon` and `nette/utils` in the package's own development and CI, to clear published security advisories. The package's code has not changed. Your app has its own copies through Laravel: run `composer update egulias/email-validator league/commonmark nesbot/carbon nette/utils` to update them.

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
