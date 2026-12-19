<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Events;

use Wearepixel\Cart\Cart;

final readonly class CartClearing
{
    public function __construct(
        public Cart $cart,
    ) {}
}
