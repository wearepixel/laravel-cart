<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers;

use Illuminate\Contracts\Redis\Factory;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;

class RedisDriver implements CartDriver
{
    /**
     * @param  int  $ttl  Seconds a cart is kept after it was last changed.
     */
    public function __construct(
        private Factory $redis,
        private string $connection = 'default',
        private int $ttl = 604800,
    ) {}

    public function get(string $key): array
    {
        $data = $this->redis->connection($this->connection)->get($this->redisKey($key));

        return $data ? (json_decode($data, true) ?? []) : [];
    }

    public function put(string $key, array $carts): void
    {
        $this->redis->connection($this->connection)->setex($this->redisKey($key), $this->ttl, json_encode($carts, JSON_THROW_ON_ERROR));
    }

    public function forget(string $key): void
    {
        $this->redis->connection($this->connection)->del($this->redisKey($key));
    }

    private function redisKey(string $key): string
    {
        return 'cart:'.$key;
    }
}
