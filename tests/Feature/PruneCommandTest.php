<?php

declare(strict_types=1);

use Wearepixel\Cart\Models\StoredCart;

function storedCart(string $key, int $daysOld): void
{
    $cart = new StoredCart(['key' => $key, 'content' => ['cart' => ['items' => []]]]);
    $cart->timestamps = false;
    $cart->forceFill(['created_at' => now()->subDays($daysOld), 'updated_at' => now()->subDays($daysOld)])->save();
}

beforeEach(function () {
    storedCart('fresh', 2);
    storedCart('month-old', 31);
    storedCart('week-old', 8);
});

test('carts not changed for the configured number of days are deleted', function () {
    $this->artisan('cart:prune')->expectsOutput('Deleted 1 cart.')->assertSuccessful();

    expect(StoredCart::pluck('key')->all())->toBe(['fresh', 'week-old']);
});

test('the number of days can be given', function () {
    $this->artisan('cart:prune', ['--days' => 7])->expectsOutput('Deleted 2 carts.')->assertSuccessful();

    expect(StoredCart::pluck('key')->all())->toBe(['fresh']);
});

test('a number of days below 1 deletes nothing', function (string $days) {
    $this->artisan('cart:prune', ['--days' => $days])->assertFailed();

    expect(StoredCart::count())->toBe(3);
})->with(['0', '-5', 'all']);
