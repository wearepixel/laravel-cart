[![Laravel Cart](.github/banner.png)](https://wearepixel.com.au/docs/laravel-cart)

[![Latest Version on Packagist](https://img.shields.io/packagist/v/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![Tests](https://img.shields.io/github/actions/workflow/status/wearepixel/laravel-cart/tests.yml?branch=master&label=tests)](https://github.com/wearepixel/laravel-cart/actions/workflows/tests.yml)
[![PHP Version](https://img.shields.io/packagist/php-v/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![Total Downloads](https://img.shields.io/packagist/dt/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)
[![License](https://img.shields.io/packagist/l/wearepixel/laravel-cart.svg)](https://packagist.org/packages/wearepixel/laravel-cart)

A shopping cart for Laravel with item and cart conditions, coupons, tax rules, shipping rates and session, database or Redis storage. Full documentation is at [wearepixel.com.au/docs/laravel-cart](https://wearepixel.com.au/docs/laravel-cart).

## Requirements

- PHP 8.3+
- Laravel 11, 12 or 13

For Laravel 10 and below, use [version 1](https://github.com/wearepixel/laravel-cart/releases/tag/1.0.12).

## Installation

```bash
composer require wearepixel/laravel-cart
```

## Usage

```php
use Wearepixel\Cart\CartCondition;
use Wearepixel\Cart\Facades\CartFacade as Cart;

Cart::add(455, 'Sample Item', 100.00, 2, ['size' => 'L']);

Cart::condition(new CartCondition([
    'name'   => 'GST',
    'type'   => 'tax',
    'target' => 'subtotal',
    'value'  => '10%',
]));

Cart::getSubTotal(); // 220.0
Cart::getTotal();    // 220.0

Cart::update(455, ['quantity' => 1]); // adds 1, so the quantity is now 3
Cart::remove(455);
Cart::clear();
```

The docs cover [conditions](https://wearepixel.com.au/docs/laravel-cart/v3/conditions), [storage drivers](https://wearepixel.com.au/docs/laravel-cart/v3/storage-drivers), [coupons, tax rules and shipping rates](https://wearepixel.com.au/docs/laravel-cart/v3/first-class-objects), [testing](https://wearepixel.com.au/docs/laravel-cart/v3/testing) and [Livewire and Inertia](https://wearepixel.com.au/docs/laravel-cart/v3/livewire-inertia).

## Upgrading from 2.x

See the [upgrade guide](https://wearepixel.com.au/docs/laravel-cart/v3/upgrade-guide).

## Testing

```bash
vendor/bin/pest
```

## Credits

This package was originally created by [darryldecode](https://github.com/darryldecode) and has since been rebuilt with new features and updates.

## License

MIT. See the [license file](LICENSE.md).
