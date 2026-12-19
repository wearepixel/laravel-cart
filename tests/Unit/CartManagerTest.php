<?php

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Events\Dispatcher;
use Illuminate\Foundation\Auth\User;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartManager;
use Wearepixel\Cart\Models\StoredCart;

/**
 * @param  array<string, mixed>  $config
 */
function managerForRequest(Store $session, array $config = [], int|string|null $userId = null): CartManager
{
    $container = new Container;
    $container->instance('session', $session);
    $container->instance('events', new Dispatcher);
    $container->instance('config', new Repository(['cart' => ['driver' => 'session', ...$config]]));
    $container->instance('auth', new class($userId)
    {
        public function __construct(private int|string|null $userId) {}

        public function guard(string $name): object
        {
            $id = $name === 'web' ? $this->userId : null;

            return new class($id)
            {
                public function __construct(private int|string|null $id) {}

                public function id(): int|string|null
                {
                    return $this->id;
                }
            };
        }
    });

    return new CartManager($container);
}

function cartForRequest(Store $session, string $driver = 'session'): Cart
{
    return managerForRequest($session, ['driver' => $driver])->cart();
}

function user(int $id): User
{
    return (new User)->forceFill(['id' => $id]);
}

afterEach(fn () => Cart::resolveKeyUsing(null));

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

    expect($cart->items()->count())->toBe(1);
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
    expect($cart->key())->not->toBe('cart_from_3_1');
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
    expect(StoredCart::count())->toBe(1);
});

test('a logged-in user keeps the session cart unless carts are kept by user', function () {
    $session = startedSession();

    $guest = managerForRequest($session);
    $loggedIn = managerForRequest($session, userId: 5);

    expect($loggedIn->key())->toBe($guest->key())
        ->and($loggedIn->userKey())->toBeNull();
});

describe('carts kept by user', function () {
    beforeEach(function () {
        $this->config = ['driver' => 'database', 'user_carts' => true];
    });

    test('a user reaches the same cart from any session, and nobody else reaches it', function () {
        managerForRequest(startedSession(), $this->config, userId: 5)->cart()->add(1, 'Shirt', 3000, 1);

        $sameUser = managerForRequest(startedSession(), $this->config, userId: 5)->cart();
        $otherUser = managerForRequest(startedSession(), $this->config, userId: 6)->cart();
        $guest = managerForRequest(startedSession(), $this->config)->cart();

        expect($sameUser->has(1))->toBeTrue()
            ->and($otherUser->isEmpty())->toBeTrue()
            ->and($guest->isEmpty())->toBeTrue()
            ->and($sameUser->key())->toBe('user:web:5')
            ->and($otherUser->key())->toBe('user:web:6');
    });

    test('logging out leaves the user\'s cart behind', function () {
        $session = startedSession();

        managerForRequest($session, $this->config, userId: 5)->cart()->add(1, 'Shirt', 3000, 1);

        expect(managerForRequest($session, $this->config)->cart()->isEmpty())->toBeTrue();
    });

    test('a user on another guard does not get a user cart', function () {
        $session = startedSession();

        $manager = managerForRequest($session, [...$this->config, 'guard' => 'admin'], userId: 5);

        expect($manager->userKey())->toBeNull()
            ->and($manager->key())->toStartWith('cart_');
    });

    test('a guest key can never be a user key', function () {
        $manager = managerForRequest(startedSession(), $this->config);

        expect($manager->guestKey())->not->toContain(':')
            ->and($manager->userKey(user(5)))->toBe('user:web:5');
    });

    test('what a guest added is merged into the user\'s cart at login, for every named cart', function () {
        managerForRequest(startedSession(), $this->config, userId: 5)->cart()->add(1, 'Shirt', 3000, 1);

        $session = startedSession();
        $guest = managerForRequest($session, $this->config);
        $guest->cart()->add(1, 'Shirt', 3000, 2);
        $guest->cart()->add(2, 'Hat', 1500, 1);
        $guest->cart()->instance('wishlist')->add(3, 'Socks', 500, 1);
        $guestKey = $guest->guestKey();

        $guest->mergeGuestCartInto(user(5));

        $cart = managerForRequest($session, $this->config, userId: 5)->cart();

        expect($cart->get(1)->quantity)->toBe(3)
            ->and($cart->has(2))->toBeTrue()
            ->and($cart->instance('wishlist')->has(3))->toBeTrue()
            ->and(StoredCart::pluck('key')->all())->toBe(['user:web:5'])
            ->and($cart->forKey($guestKey)->isEmpty())->toBeTrue();
    });

    test('another user\'s cart is not touched by a merge', function () {
        managerForRequest(startedSession(), $this->config, userId: 6)->cart()->add(9, 'Theirs', 100, 1);

        $guest = managerForRequest(startedSession(), $this->config);
        $guest->cart()->add(1, 'Shirt', 3000, 1);
        $guest->mergeGuestCartInto(user(5));

        expect(managerForRequest(startedSession(), $this->config, userId: 6)->cart()->items()->keys()->all())->toBe([9]);
    });
});

test('user ids that differ only by case get different keys whatever the database collation', function () {
    $manager = managerForRequest(startedSession(), ['user_carts' => true]);

    $userWithId = fn (string $id) => (new class extends User
    {
        protected $keyType = 'string';
    })->forceFill(['id' => $id]);

    $lower = $manager->userKey($userWithId('ab3'));
    $upper = $manager->userKey($userWithId('AB3'));

    expect(strtolower($lower))->not->toBe(strtolower($upper))
        ->and($manager->userKey(user(5)))->toBe('user:web:5');
});

test('the guest cart is still merged at login when a key resolver leaves this visitor to the default', function () {
    Cart::resolveKeyUsing(fn () => null);

    $manager = managerForRequest(startedSession(), ['driver' => 'database', 'user_carts' => true]);
    $manager->cart()->add(1, 'Shirt', 3000, 1);
    $manager->mergeGuestCartInto(user(5));

    expect(StoredCart::pluck('key')->all())->toBe(['user:web:5']);

    Cart::resolveKeyUsing(fn () => 'tenant-7');
    $manager->cart()->forKey($manager->guestKey())->add(2, 'Hat', 1500, 1);
    $manager->mergeGuestCartInto(user(5));

    expect($manager->cart()->forKey('user:web:5')->has(2))->toBeFalse();
});

test('a returning user on a new session keeps their cart with the session and database drivers together', function () {
    $config = ['driver' => 'multi', 'user_carts' => true];

    managerForRequest(startedSession(), $config, userId: 5)->cart()->add(9, 'From last week', 100, 1);

    $cart = managerForRequest(startedSession(), $config, userId: 5)->cart();
    $cart->add(1, 'Shirt', 3000, 1);

    expect($cart->items()->keys()->all())->toBe([9, 1]);
});

test('nothing is merged at login unless carts are kept by user', function () {
    $session = startedSession();
    $manager = managerForRequest($session, ['driver' => 'database']);
    $manager->cart()->add(1, 'Shirt', 3000, 1);

    $manager->mergeGuestCartInto(user(5));

    expect($manager->cart()->has(1))->toBeTrue()
        ->and(StoredCart::pluck('key')->all())->toBe([$manager->guestKey()]);
});

test('a custom key resolver decides the key, and null falls back to the session', function () {
    $manager = managerForRequest(startedSession(), ['user_carts' => true], userId: 5);

    Cart::resolveKeyUsing(fn () => 'tenant-7');
    expect($manager->cart()->key())->toBe('tenant-7');

    Cart::resolveKeyUsing(fn () => null);
    expect($manager->cart()->key())->toBe('user:web:5');
});
