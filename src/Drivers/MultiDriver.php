<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers;

use InvalidArgumentException;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;

/**
 * Writes to every driver and reads from the first that has the cart.
 */
class MultiDriver implements CartDriver
{
    /**
     * @param  list<CartDriver>  $drivers
     */
    public function __construct(private array $drivers)
    {
        if ($drivers === []) {
            throw new InvalidArgumentException('MultiDriver requires at least one driver.');
        }
    }

    public function get(string $key): array
    {
        foreach ($this->drivers as $driver) {
            if (($carts = $driver->get($key)) !== []) {
                return $carts;
            }
        }

        return [];
    }

    public function put(string $key, array $carts): void
    {
        foreach ($this->drivers as $driver) {
            $driver->put($key, $carts);
        }
    }

    public function forget(string $key): void
    {
        foreach ($this->drivers as $driver) {
            $driver->forget($key);
        }
    }
}
