<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Manager;
use Illuminate\Support\Str;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Drivers\DatabaseDriver;
use Wearepixel\Cart\Drivers\MultiDriver;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Drivers\RedisDriver;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Models\StoredCart;

class CartManager extends Manager
{
    // Not the name 3.x used: its carts hold float amounts and must not be read as minor units.
    private const SESSION_KEY_NAME = 'cart_key';

    private const GUEST_KEY_PREFIX = 'cart_';

    // Guest keys never contain a colon, so a guest key cannot be made to match a user's.
    private const USER_KEY_PREFIX = 'user:';

    public function getDefaultDriver(): string
    {
        return $this->config->get('cart.driver', 'session');
    }

    public function cart(): Cart
    {
        return new Cart($this->driver(), $this->container['events'], fn () => $this->key());
    }

    /**
     * What the visitor's cart is stored under: a custom resolver's answer, then the logged-in user
     * when cart.user_carts is on, then the session.
     */
    public function key(): string
    {
        return $this->customKey() ?? $this->userKey() ?? $this->guestKey();
    }

    private function customKey(): ?string
    {
        $key = Cart::keyResolver()?->__invoke($this->container);

        return is_string($key) && $key !== '' ? $key : null;
    }

    // Never the session id: a replayed pre-login cookie would then reach the cart.
    public function guestKey(): string
    {
        $session = $this->container['session'];

        if (! $session->has(self::SESSION_KEY_NAME)) {
            $session->put(self::SESSION_KEY_NAME, self::GUEST_KEY_PREFIX.Str::random(40));
        }

        return $session->get(self::SESSION_KEY_NAME);
    }

    /**
     * The key of a user's cart, or null when carts are not kept by user or nobody is logged in.
     */
    public function userKey(?Authenticatable $user = null): ?string
    {
        if (! $this->config->get('cart.user_carts', false)) {
            return null;
        }

        $guard = $this->guard();

        $id = $user ? $user->getAuthIdentifier() : $this->container['auth']->guard($guard)->id();

        if ($id === null) {
            return null;
        }

        // Some databases compare keys without regard to case, which would let two ids that differ only by case share a cart.
        $id = is_int($id) || ctype_digit((string) $id) ? $id : hash('sha256', (string) $id);

        return self::USER_KEY_PREFIX.$guard.':'.$id;
    }

    /**
     * Moves what a visitor added before logging in into the user's cart, for every named cart.
     * An item a listener stops stays in the guest cart.
     */
    public function mergeGuestCartInto(Authenticatable $user): void
    {
        $userKey = $this->userKey($user);

        if ($userKey === null || $this->customKey() !== null) {
            return;
        }

        $guestKey = $this->guestKey();
        $guest = new Cart($this->driver(), $this->container['events'], $guestKey);

        foreach ($guest->instances() as $name) {
            $guest->forKey($userKey)->instance($name)->absorb($guest->instance($name));
        }
    }

    public function guard(): string
    {
        return $this->config->get('cart.guard') ?? $this->config->get('auth.defaults.guard', 'web');
    }

    public function createSessionDriver(): CartDriver
    {
        return new SessionDriver($this->container['session']);
    }

    public function createDatabaseDriver(): CartDriver
    {
        return new DatabaseDriver($this->config->get('cart.drivers.database.model') ?? StoredCart::class);
    }

    public function createRedisDriver(): CartDriver
    {
        $config = $this->config->get('cart.drivers.redis', []);

        return new RedisDriver(
            $this->container['redis'],
            $config['connection'] ?? 'default',
            $config['ttl'] ?? 604800,
        );
    }

    public function createNullDriver(): CartDriver
    {
        return new NullDriver;
    }

    public function createMultiDriver(): CartDriver
    {
        $names = $this->config->get('cart.drivers.multi', ['session', 'database']);

        return new MultiDriver(array_map(fn (string $name) => $this->driver($name), $names));
    }
}
