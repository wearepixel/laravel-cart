<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Concerns\HasCart;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

class FakeComponent
{
    use HasCart;

    public array $cartItems = [];
    public int $cartTotal = 0;
    public int $cartSubtotal = 0;
    public int $cartCount = 0;

    public function __construct(private Cart $cart) {}

    protected function getCart(): Cart
    {
        return $this->cart;
    }
}

function makeComponent(): FakeComponent
{
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $cart = new Cart(
        new SessionDriver(new SessionMock, 'TESTKEY'),
        $events,
        'cart'
    );

    return new FakeComponent($cart);
}

beforeEach(function () {
    $this->component = makeComponent();
});

afterEach(fn () => Mockery::close());

describe('HasCart trait', function () {
    test('refreshCart() populates cartItems', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 2);

        expect($this->component->cartItems)->not->toBeEmpty();
    });

    test('cartAdd() adds an item and refreshes state', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 1);

        expect($this->component->cartCount)->toBe(1);
        expect($this->component->cartSubtotal)->toBe(5000);
    });

    test('cartRemove() removes an item and refreshes state', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 1);
        $this->component->cartRemove(1);

        expect($this->component->cartCount)->toBe(0);
    });

    test('cartUpdate() updates an item and refreshes state', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 1);
        $this->component->cartUpdate(1, ['price' => 2000]);

        expect($this->component->cartTotal)->toBe(2000);
    });

    test('the quantity methods change the quantity and refresh state', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 1);

        $this->component->cartUpdateQuantity(1, 3);
        expect($this->component->cartCount)->toBe(3);

        $this->component->cartIncrement(1, 2);
        expect($this->component->cartCount)->toBe(5);

        $this->component->cartDecrement(1);
        expect($this->component->cartCount)->toBe(4);
    });

    test('cartClear() empties the cart and refreshes state', function () {
        $this->component->cartAdd(1, 'Widget', 5000, 1);
        $this->component->cartClear();

        expect($this->component->cartCount)->toBe(0);
        expect($this->component->cartItems)->toBeEmpty();
    });

    test('cartTotal reflects the cart total', function () {
        $this->component->cartAdd(1, 'Widget', 10000, 1);

        expect($this->component->cartTotal)->toBe(10000);
    });
});
