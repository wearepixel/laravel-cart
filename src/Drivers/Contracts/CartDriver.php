<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers\Contracts;

/**
 * Stores everything kept under one cart key: each named cart's items and conditions.
 */
interface CartDriver
{
    /**
     * @return array<string, array{items?: array<int|string, array<string, mixed>>, conditions?: array<string, array<string, mixed>>}> Carts by name, or [] when nothing is stored.
     */
    public function get(string $key): array;

    /**
     * @param  array<string, array{items?: array<int|string, array<string, mixed>>, conditions?: array<string, array<string, mixed>>}>  $carts
     */
    public function put(string $key, array $carts): void;

    public function forget(string $key): void;
}
