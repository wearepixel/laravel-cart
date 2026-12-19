<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Contracts\Buyable;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidItemException;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

class BuyableTicket implements Buyable
{
    public function __construct(private mixed $price = 4500) {}

    public function cartItemId(): int|string
    {
        return 'ticket-1';
    }

    public function cartItemName(): string
    {
        return 'Ticket';
    }

    public function cartItemPrice(): int
    {
        return $this->price;
    }
}

class BuyableProduct extends Model implements Buyable
{
    protected $guarded = [];

    public function cartItemId(): int|string
    {
        return $this->id;
    }

    public function cartItemName(): string
    {
        return $this->name;
    }

    public function cartItemPrice(): int
    {
        return $this->price_in_cents;
    }
}

beforeEach(function () {
    $this->cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), new Dispatcher, 'cart');
});

test('a buyable is added with its own id, name and price', function () {
    $this->cart->add(new BuyableTicket);

    $item = $this->cart->get('ticket-1');

    expect($item->name)->toBe('Ticket')
        ->and($item->price)->toBe(4500)
        ->and($item->quantity)->toBe(1)
        ->and($item->associatedModel)->toBeNull();
});

test('the second argument of a buyable is its quantity', function () {
    $this->cart->add(new BuyableTicket, 3);

    expect($this->cart->get('ticket-1')->quantity)->toBe(3)
        ->and($this->cart->total())->toBe(13500);
});

test('a buyable takes attributes and conditions by name', function () {
    $this->cart->add(
        new BuyableTicket,
        quantity: 2,
        attributes: ['seat' => 'A1'],
        conditions: Condition::percentage('Member', -10),
    );

    $item = $this->cart->get('ticket-1');

    expect($item->attributes->seat)->toBe('A1')
        ->and($item->total())->toBe(8100);
});

test('adding a buyable again adds to its quantity', function () {
    $this->cart->add(new BuyableTicket, 2);
    $this->cart->add(new BuyableTicket);

    expect($this->cart->get('ticket-1')->quantity)->toBe(3);
});

test('a buyable model is associated with its item', function () {
    $this->cart->add(new BuyableProduct(['id' => 7, 'name' => 'Shirt', 'price_in_cents' => 2500]), 2);

    $item = $this->cart->get(7);

    expect($item->associatedModel)->toBe(BuyableProduct::class)
        ->and($item->subtotal())->toBe(5000);
});

test('a buyable with a price that is not in minor units is rejected', function () {
    expect(fn () => $this->cart->add(new BuyableProduct(['id' => 7, 'name' => 'Shirt', 'price_in_cents' => 25.00])))
        ->toThrow(TypeError::class);

    expect($this->cart->isEmpty())->toBeTrue();
});

test('a buyable cannot be added with a quantity that is not a number', function () {
    expect(fn () => $this->cart->add(new BuyableTicket, 'two'))->toThrow(InvalidItemException::class);

    expect($this->cart->isEmpty())->toBeTrue();
});
