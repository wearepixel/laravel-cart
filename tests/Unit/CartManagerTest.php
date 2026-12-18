<?php

use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartManager;
use Wearepixel\Cart\Tests\Helpers\MockCartModel;

function cartForRequest(Store $session, string $driver = 'session'): Cart
{
    $container = new Container;
    $container->instance('session', $session);
    $container->instance('config', new class($driver)
    {
        public function __construct(private string $driver) {}

        public function get(string $key, mixed $default = null): mixed
        {
            return match ($key) {
                'cart.driver' => $this->driver,
                'cart.storage.database' => [
                    'model' => MockCartModel::class,
                    'id' => 'session_id',
                    'items' => 'items',
                    'conditions' => 'conditions',
                ],
                default => $default,
            };
        }
    });

    return new Cart(
        (new CartManager($container))->driver(),
        new Dispatcher,
        'cart'
    );
}

function startedSession(?string $id = null): Store
{
    $session = new Store('laravel_session', new ArraySessionHandler(10), $id);
    $session->start();

    return $session;
}

test('the cart survives the session id changing at login', function () {
    $session = new Store('laravel_session', new ArraySessionHandler(10));
    $session->start();

    cartForRequest($session)->add(1, 'Sample Item', 1000, 1);

    $session->migrate(true);

    $cart = cartForRequest($session);

    expect($cart->getContent()->count())->toBe(1);
    expect($cart->has(1))->toBeTrue();
});

test('a session cart saved by 3.x is not read', function () {
    $session = startedSession();
    $session->put($session->getId().'_cart_items', [
        1 => ['id' => 1, 'name' => 'Keyed by session id', 'price' => 10.00, 'quantity' => 1, 'attributes' => [], 'conditions' => []],
    ]);
    $session->put('cart_session_key', 'cart_from_3_1');
    $session->put('cart_from_3_1_cart_items', [
        2 => ['id' => 2, 'name' => 'Keyed by the 3.1 cart key', 'price' => 1000, 'quantity' => 1, 'attributes' => [], 'conditions' => []],
    ]);

    $cart = cartForRequest($session);

    expect($cart->isEmpty())->toBeTrue();
    expect($cart->getSessionKey())->not->toBe('cart_from_3_1');
});

test('a new session starts with an empty cart', function () {
    $first = new Store('laravel_session', new ArraySessionHandler(10));
    $first->start();
    cartForRequest($first)->add(1, 'Sample Item', 1000, 1);

    $second = new Store('laravel_session', new ArraySessionHandler(10));
    $second->start();

    expect(cartForRequest($second)->isEmpty())->toBeTrue();
});

test('the cart survives the session id changing at login with the database driver', function () {
    $session = startedSession();

    cartForRequest($session, 'database')->add(1, 'Sample Item', 1000, 1);

    $session->migrate(true);

    expect(cartForRequest($session, 'database')->has(1))->toBeTrue();
});

test('replaying the session id from before login does not reach the cart', function () {
    $session = startedSession();
    $idBeforeLogin = $session->getId();

    cartForRequest($session, 'database')->add(1, 'Sample Item', 1000, 1);

    $session->migrate(true);
    cartForRequest($session, 'database')->add(2, 'Bought After Login', 2000, 1);

    $replayed = cartForRequest(startedSession($idBeforeLogin), 'database');

    expect($replayed->isEmpty())->toBeTrue();
    expect(MockCartModel::count())->toBe(1);
});

test('a database cart saved by 3.x is not read', function () {
    $session = startedSession();
    $session->put('cart_session_key', 'cart_from_3_1');

    foreach ([$session->getId(), 'cart_from_3_1'] as $key) {
        MockCartModel::create([
            'session_id' => $key,
            'items' => [1 => ['id' => 1, 'name' => 'Sample Item', 'price' => 1000, 'quantity' => 1, 'attributes' => [], 'conditions' => []]],
            'conditions' => [],
        ]);
    }

    expect(cartForRequest($session, 'database')->isEmpty())->toBeTrue();
});
