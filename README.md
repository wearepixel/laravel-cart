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
use Wearepixel\Cart\CartCondition;
use Wearepixel\Cart\Facades\CartFacade as Cart;

// Amounts are integers in minor units: 10000 is 100.00.
Cart::add(455, 'Sample Item', 10000, 2, ['size' => 'L']);

Cart::condition(new CartCondition([
    'name'   => 'GST',
    'type'   => 'tax',
    'target' => 'subtotal',
    'value'  => '10%',
]));

Cart::getSubTotal(); // 22000
Cart::getTotal();    // 22000

Cart::update(455, ['quantity' => 1]); // adds 1, so the quantity is now 3
Cart::remove(455);
Cart::clear();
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
