<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Closure;
use Illuminate\Support\Manager;
use Illuminate\Support\Str;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Drivers\DatabaseDriver;
use Wearepixel\Cart\Drivers\MultiDriver;
use Wearepixel\Cart\Drivers\NullDriver;
use Wearepixel\Cart\Drivers\RedisDriver;
use Wearepixel\Cart\Drivers\SessionDriver;

class CartManager extends Manager
{
    public function getDefaultDriver(): string
    {
        return $this->config->get('cart.driver', 'session');
    }

    private const SESSION_KEY_NAME = 'cart_session_key';

    private ?string $sessionIdAtFirstUse = null;

    // Never the session id: a replayed pre-login cookie would then reach the cart.
    public function sessionKey(): string
    {
        $session = $this->container['session'];

        if (! $session->has(self::SESSION_KEY_NAME)) {
            $this->sessionIdAtFirstUse = $session->getId();
            $session->put(self::SESSION_KEY_NAME, 'cart_'.Str::random(40));
        }

        return $session->get(self::SESSION_KEY_NAME);
    }

    /**
     * @param  Closure(string): CartDriver  $factory
     */
    public function driverForSession(Closure $factory): CartDriver
    {
        $sessionKey = $this->sessionKey();

        if ($this->sessionIdAtFirstUse === null) {
            return $factory($sessionKey);
        }

        // Carts saved by earlier versions are keyed by the session id.
        $keyedBySessionId = $factory($this->sessionIdAtFirstUse);

        if ($keyedBySessionId->getItems() === [] && $keyedBySessionId->getConditions() === []) {
            return $factory($sessionKey);
        }

        $keyedBySessionId->setSessionKey($sessionKey);

        return $keyedBySessionId;
    }

    public function createSessionDriver(): CartDriver
    {
        return $this->driverForSession(fn (string $sessionKey) => new SessionDriver(
            $this->container['session'],
            $sessionKey,
        ));
    }

    public function createDatabaseDriver(): CartDriver
    {
        $config = $this->config->get('cart.storage.database');

        return $this->driverForSession(fn (string $sessionKey) => new DatabaseDriver(
            $config['model'],
            $config['id'],
            $config['items'],
            $config['conditions'],
            $sessionKey,
        ));
    }

    public function createRedisDriver(): CartDriver
    {
        $config = $this->config->get('cart.drivers.redis', []);

        return $this->driverForSession(fn (string $sessionKey) => new RedisDriver(
            $this->container['redis'],
            $sessionKey,
            $config['connection'] ?? 'default',
            $config['ttl'] ?? 604800,
        ));
    }

    public function createNullDriver(): CartDriver
    {
        return new NullDriver($this->sessionKey());
    }

    public function createMultiDriver(): CartDriver
    {
        $names = $this->config->get('cart.drivers.multi', ['session', 'database']);
        $drivers = array_map(fn (string $name) => $this->driver($name), $names);

        return new MultiDriver($drivers);
    }
}
