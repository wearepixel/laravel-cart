<?php

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartManager;

function cartForRequest(Store $session): Cart
{
    $container = new Container;
    $container->instance('session', $session);
    $container->instance('config', new class
    {
        public function get(string $key, mixed $default = null): mixed
        {
            return $key === 'cart.driver' ? 'session' : $default;
        }
    });

    $driver = (new CartManager($container))->driver();

    return new Cart($driver, new Dispatcher, 'cart', ['format_numbers' => false, 'decimals' => 0, 'round_mode' => 'down']);
}

test('the cart survives the session id changing at login', function () {
    $session = new Store('laravel_session', new ArraySessionHandler(10));
    $session->start();

    cartForRequest($session)->add(1, 'Sample Item', 10.00, 1);

    $session->migrate(true);

    $cart = cartForRequest($session);

    expect($cart->getContent()->count())->toBe(1);
    expect($cart->has(1))->toBeTrue();
});

test('a cart stored under the session id before upgrading is still found', function () {
    $session = new Store('laravel_session', new ArraySessionHandler(10));
    $session->start();
    $session->put($session->getId().'_cart_items', [
        1 => ['id' => 1, 'name' => 'Sample Item', 'price' => 10.00, 'quantity' => 1, 'attributes' => [], 'conditions' => []],
    ]);

    expect(cartForRequest($session)->has(1))->toBeTrue();
});

test('a new session starts with an empty cart', function () {
    $first = new Store('laravel_session', new ArraySessionHandler(10));
    $first->start();
    cartForRequest($first)->add(1, 'Sample Item', 10.00, 1);

    $second = new Store('laravel_session', new ArraySessionHandler(10));
    $second->start();

    expect(cartForRequest($second)->isEmpty())->toBeTrue();
});
