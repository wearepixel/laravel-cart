<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Concerns;

use Wearepixel\Cart\Cart;

class ShareCartWithInertia
{
    public static function data(?Cart $cart = null): array
    {
        $cart ??= app('cart');

        return [
            'items' => $cart->items()->toArray(),
            'subtotal' => $cart->subtotal(),
            'total' => $cart->total(),
            'count' => (int) $cart->quantity(),
        ];
    }
}
