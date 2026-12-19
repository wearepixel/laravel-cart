<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Events;

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartItem;

final readonly class ItemRemoved
{
    public function __construct(
        public Cart $cart,
        public CartItem $item,
    ) {}
}
