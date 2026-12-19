<?php

declare(strict_types=1);

use Wearepixel\Cart\Facades\Cart;

afterEach(fn () => Cart::formatUsing(null));

test('an amount is formatted in the configured currency and locale', function () {
    config(['cart.currency' => 'AUD', 'cart.locale' => 'en_AU']);

    expect(Cart::format(123456))->toBe('$1,234.56')
        ->and(Cart::format(-500))->toBe('-$5.00')
        ->and(Cart::format(0))->toBe('$0.00');
});

test('the currency defaults to USD and the locale to the application locale', function () {
    expect(Cart::format(3000))->toBe('$30.00');

    app()->setLocale('de');

    expect(Cart::format(123456))->toContain('1.234,56');
});

test('the currency and locale can be given for one call', function () {
    expect(Cart::format(123456, 'EUR', 'de_DE'))->toContain('1.234,56')->toContain('€');
});

test('the number of minor units follows the currency', function () {
    expect(Cart::format(1500, 'JPY', 'en_US'))->toBe('¥1,500')
        ->and(Cart::format(1500, 'KWD', 'en_US'))->toContain('1.500');
});

test('a custom formatter replaces the default and receives the configured currency and locale', function () {
    config(['cart.currency' => 'NZD', 'cart.locale' => 'en_NZ']);

    Cart::formatUsing(fn (int $amount, string $currency, string $locale) => "{$amount} {$currency} {$locale}");

    expect(Cart::format(3000))->toBe('3000 NZD en_NZ')
        ->and(Cart::format(3000, 'USD'))->toBe('3000 USD en_NZ');
});
