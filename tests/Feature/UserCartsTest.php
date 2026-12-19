<?php

declare(strict_types=1);

use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Auth\User;
use Tests\FeatureTestCase;
use Wearepixel\Cart\Facades\Cart;
use Wearepixel\Cart\Models\StoredCart;

beforeEach(function () {
    $this->cartDriver = 'database';
    $this->userCarts = true;
});

function cartOf(FeatureTestCase $test, ?string $session): array
{
    return $test->browse('GET', '/cart', $session)->json();
}

test('what a guest added follows them to another device once they log in', function () {
    $guest = $this->sessionIdFrom($this->browse('POST', '/cart/items')->assertNoContent());
    $loggedIn = $this->sessionIdFrom($this->browse('POST', '/login', $guest)->assertNoContent());

    expect(cartOf($this, $loggedIn))->toBe(['user' => FeatureTestCase::EMAIL, 'items' => ['Shirt']]);

    $otherDevice = $this->sessionIdFrom($this->browse('POST', '/login')->assertNoContent());

    expect(cartOf($this, $otherDevice))->toBe(['user' => FeatureTestCase::EMAIL, 'items' => ['Shirt']])
        ->and(StoredCart::pluck('key')->all())->toBe(['user:web:1']);
});

test('logging out leaves the cart with the user, not the browser', function () {
    $guest = $this->sessionIdFrom($this->browse('POST', '/cart/items')->assertNoContent());
    $loggedIn = $this->sessionIdFrom($this->browse('POST', '/login', $guest)->assertNoContent());
    $loggedOut = $this->sessionIdFrom($this->browse('POST', '/logout', $loggedIn)->assertNoContent());

    expect(cartOf($this, $loggedOut))->toBe(['user' => null, 'items' => []])
        ->and(cartOf($this, $guest))->toBe(['user' => null, 'items' => []])
        ->and(StoredCart::pluck('key')->all())->toBe(['user:web:1']);
});

test('a login on another guard does not move the guest cart', function () {
    $this->refreshApplication();

    Cart::add(1, 'Shirt', 3000, 1);
    $guestKey = Cart::key();

    event(new Login('admin', User::first(), false));

    expect(StoredCart::pluck('key')->all())->toBe([$guestKey]);
});

test('the guest cart stays in the session when carts are not kept by user', function () {
    $this->userCarts = false;

    $guest = $this->sessionIdFrom($this->browse('POST', '/cart/items')->assertNoContent());
    $loggedIn = $this->sessionIdFrom($this->browse('POST', '/login', $guest)->assertNoContent());

    expect(cartOf($this, $loggedIn)['items'])->toBe(['Shirt'])
        ->and(StoredCart::value('key'))->toStartWith('cart_');
});

test('the cart follows a login made during the same request', function () {
    $this->refreshApplication();

    $cart = app('cart');
    $cart->add(1, 'Shirt', 3000, 1);

    expect($cart->key())->toStartWith('cart_');

    auth()->login(User::first());

    expect($cart->key())->toBe('user:web:1')
        ->and($cart->has(1))->toBeTrue()
        ->and(Cart::has(1))->toBeTrue();
});

test('the cart and its drivers are built again for each request in a long-lived worker', function () {
    $this->refreshApplication();

    $manager = app('cart.manager');
    $cart = app('cart');
    Cart::add(1, 'Shirt', 3000, 1);

    app()->forgetScopedInstances();

    expect(app('cart.manager'))->not->toBe($manager)
        ->and(app('cart'))->not->toBe($cart)
        ->and(Cart::getFacadeRoot())->toBe(app('cart'));
});
