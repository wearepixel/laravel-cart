[![Laravel Cart](.github/banner.png)](https://wearepixel.com.au/docs/laravel-cart)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![Tests](https://img.shields.io/github/actions/workflow/status/wearepixel/laravel-cart/tests.yml?branch=master&label=tests)](https://github.com/wearepixel/laravel-cart/actions/workflows/tests.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![Total Downloads](https://img.shields.io/packagist/dt/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![License](https://img.shields.io/packagist/l/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)

A shopping cart for Laravel with item and cart conditions, coupons, tax rules, shipping rates and session, database or Redis storage. Full documentation is at [wearepixel.com.au/docs/laravel-cart](https://wearepixel.com.au/docs/laravel-cart).

## Requirements

- PHP 8.4+
- Laravel 12 or 13

For Laravel 11 or PHP 8.3, use version 3. For Laravel 10 and below, use [version 1](https://github.com/wearepixel/laravel-cart/releases/tag/1.0.12).

## Installation

```bash
composer require wearepixel/laravel-cart
```

## Usage

```php
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Facades\Cart;

// Amounts are integers in minor units: 10000 is 100.00.
Cart::add(455, 'Sample Item', 10000, 2, ['size' => 'L']);

Cart::condition(Condition::percentage('GST', 10)->type('tax'));

Cart::subtotal(); // 22000
Cart::total();    // 22000

Cart::increment(455);         // the quantity is now 3
Cart::updateQuantity(455, 1); // and now 1
Cart::remove(455);
Cart::clear();
```

### Named carts and carts kept by user

```php
Cart::instance('wishlist')->add($product); // a second cart for the same visitor
```

With the database driver, publish and run the migration, and schedule `cart:prune` to delete abandoned carts:

```bash
php artisan vendor:publish --tag=cart-migrations
php artisan migrate
```

Set `'user_carts' => true` in `config/cart.php` to store a logged-in user's cart under their user id. It then follows them between devices, and what they added as a guest is merged in at login.

### Displaying amounts

`Cart::format()` turns an amount into a string. The currency and locale come from `config/cart.php`:

```php
// config/cart.php
'currency' => env('CART_CURRENCY', 'USD'), // an ISO 4217 code
'locale' => env('CART_LOCALE'),            // null uses the application's locale
```

```php
Cart::format(Cart::total());          // "$220.00"
Cart::format(1500, 'JPY');            // "¥1,500": the yen has no minor unit
Cart::format(123456, 'EUR', 'de_DE'); // "1.234,56 €"
```

The default formatter needs the `intl` PHP extension. To format amounts your own way, set a formatter once, in a service provider:

```php
Cart::formatUsing(fn (int $amount, string $currency, string $locale) => '$'.number_format($amount / 100, 2));
```

The docs are for version 3 until 4.0 is released. They cover [conditions](https://wearepixel.com.au/docs/laravel-cart/v3/conditions), [storage drivers](https://wearepixel.com.au/docs/laravel-cart/v3/storage-drivers), [coupons, tax rules and shipping rates](https://wearepixel.com.au/docs/laravel-cart/v3/first-class-objects), [testing](https://wearepixel.com.au/docs/laravel-cart/v3/testing) and [Livewire and Inertia](https://wearepixel.com.au/docs/laravel-cart/v3/livewire-inertia).

## Upgrading

See [UPGRADE.md](UPGRADE.md) for 3.x to 4.0, and the [upgrade guide](https://wearepixel.com.au/docs/laravel-cart/v3/upgrade-guide) for 2.x to 3.0.

## Testing

```bash
vendor/bin/pest
```

## Credits

This package was originally created by [darryldecode](https://github.com/darryldecode) and has since been rebuilt with new features and updates.

## License

MIT. See the [license file](LICENSE.md).
