<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers;

use Wearepixel\Cart\Drivers\Contracts\CartDriver;

/**
 * Keeps carts in memory for the life of the object. Used by Cart::fake().
 */
class NullDriver implements CartDriver
{
    /**
     * @var array<string, array<string, array<string, mixed>>>
     */
    private array $carts = [];

    public function get(string $key): array
    {
        return $this->carts[$key] ?? [];
    }

    public function put(string $key, array $carts): void
    {
        $this->carts[$key] = $carts;
    }

    public function forget(string $key): void
    {
        unset($this->carts[$key]);
    }
}
