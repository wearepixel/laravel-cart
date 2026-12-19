<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Concerns;

use Wearepixel\Cart\Cart;

trait HasCart
{
    public array $cartItems = [];

    public int $cartTotal = 0;

    public int $cartSubtotal = 0;

    public int $cartCount = 0;

    protected function getCart(): Cart
    {
        return app('cart');
    }

    public function refreshCart(): void
    {
        $cart = $this->getCart();

        $this->cartItems = $cart->items()->toArray();
        $this->cartSubtotal = $cart->subtotal();
        $this->cartTotal = $cart->total();
        $this->cartCount = (int) $cart->quantity();
    }

    public function cartAdd(
        int|string $id,
        string $name,
        int $price,
        int $quantity = 1,
        array $attributes = [],
    ): void {
        $this->getCart()->add($id, $name, $price, $quantity, $attributes);
        $this->refreshCart();
    }

    public function cartRemove(int|string $id): void
    {
        $this->getCart()->remove($id);
        $this->refreshCart();
    }

    public function cartUpdate(int|string $id, array $data): void
    {
        $this->getCart()->update($id, $data);
        $this->refreshCart();
    }

    public function cartUpdateQuantity(int|string $id, int|float $quantity): void
    {
        $this->getCart()->updateQuantity($id, $quantity);
        $this->refreshCart();
    }

    public function cartIncrement(int|string $id, int|float $by = 1): void
    {
        $this->getCart()->increment($id, $by);
        $this->refreshCart();
    }

    public function cartDecrement(int|string $id, int|float $by = 1): void
    {
        $this->getCart()->decrement($id, $by);
        $this->refreshCart();
    }

    public function cartClear(): void
    {
        $this->getCart()->clear();
        $this->refreshCart();
    }
}
