<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Drivers;

use Illuminate\Contracts\Session\Session;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;

class SessionDriver implements CartDriver
{
    /**
     * @param  Session  $session
     */
    public function __construct(private mixed $session) {}

    public function get(string $key): array
    {
        return $this->session->get($this->sessionKey($key)) ?? [];
    }

    public function put(string $key, array $carts): void
    {
        $this->session->put($this->sessionKey($key), $carts);
    }

    public function forget(string $key): void
    {
        $this->session->forget($this->sessionKey($key));
    }

    private function sessionKey(string $key): string
    {
        return 'cart:'.$key;
    }
}
