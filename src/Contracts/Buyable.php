<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Contracts;

interface Buyable
{
    public function cartItemId(): int|string;

    public function cartItemName(): string;

    /**
     * The unit price in minor units, such as 3000 for 30.00.
     */
    public function cartItemPrice(): int;
}
