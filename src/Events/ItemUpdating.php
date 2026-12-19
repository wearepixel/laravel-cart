<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Events;

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartItem;

final readonly class ItemUpdating
{
    /**
     * @param  CartItem  $item  The item as it is before the update.
     * @param  array<string, mixed>  $changes  The data given to Cart::update().
     */
    public function __construct(
        public Cart $cart,
        public CartItem $item,
        public array $changes,
    ) {}
}
