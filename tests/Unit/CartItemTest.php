<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartItem;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidItemException;
use Wearepixel\Cart\ItemAttributeCollection;
use Wearepixel\Cart\Tests\Helpers\MockProduct;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $this->session = new SessionMock;
    $this->cart = new Cart(new SessionDriver($this->session), $events, 'SAMPLESESSIONKEY', 'shopping');
});

function sale(string $name = 'Sale', string $value = '-10%'): Condition
{
    return Condition::fromArray(['name' => $name, 'type' => 'sale', 'value' => $value]);
}

test('an item has typed properties', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2, ['size' => 'L'], sale());

    $item = $this->cart->get(455);

    expect($item)->toBeInstanceOf(CartItem::class);
    expect($item->id)->toBe(455);
    expect($item->name)->toBe('Sample Item');
    expect($item->price)->toBe(10099);
    expect($item->quantity)->toBe(2);
    expect($item->attributes)->toBeInstanceOf(ItemAttributeCollection::class);
    expect($item->attributes->size)->toBe('L');
    expect($item->conditions)->toHaveCount(1);
    expect($item->conditions[0]->name)->toBe('Sale');
    expect($item->associatedModel)->toBeNull();
    expect($item->model)->toBeNull();
});

test('an item cannot be changed from outside', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);

    $item = $this->cart->get(455);

    expect(fn () => $item->price = 1)->toThrow(Error::class);
    expect($this->cart->get(455)->price)->toBe(10099);
});

test('an item is stored and read back unchanged', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2.5, ['size' => 'L'], [sale(), sale('Clearance', '-500')], MockProduct::class);

    $stored = $this->cart->driver()->get('SAMPLESESSIONKEY')['shopping']['items'][455];

    expect($stored)->toBe([
        'id' => 455,
        'name' => 'Sample Item',
        'price' => 10099,
        'quantity' => 2.5,
        'attributes' => ['size' => 'L'],
        'conditions' => [
            ['name' => 'Sale', 'type' => 'sale', 'target' => 'subtotal', 'value' => '-10%', 'order' => 0],
            ['name' => 'Clearance', 'type' => 'sale', 'target' => 'subtotal', 'value' => '-500', 'order' => 0],
        ],
        'associatedModel' => MockProduct::class,
    ]);

    expect($this->cart->get(455)->toArray())->toBe($stored);
    expect($this->cart->get(455)->model)->toBeInstanceOf(MockProduct::class);
});

test('stored data that is not an item is left out', function (array $data) {
    (new SessionDriver($this->session))->put('SAMPLESESSIONKEY', ['shopping' => ['items' => [
        1 => $data,
        2 => ['id' => 2, 'name' => 'Good Item', 'price' => 500, 'quantity' => 1, 'attributes' => [], 'conditions' => []],
    ]]]);

    expect($this->cart->items()->keys()->all())->toBe([2]);
    expect($this->cart->total())->toBe(500);
})->with([
    'a float price' => [['id' => 1, 'name' => 'Item', 'price' => 5.0, 'quantity' => 1]],
    'no name' => [['id' => 1, 'price' => 500, 'quantity' => 1]],
    'no quantity' => [['id' => 1, 'name' => 'Item', 'price' => 500]],
    'a string quantity' => [['id' => 1, 'name' => 'Item', 'price' => 500, 'quantity' => '2']],
    'a negative quantity' => [['id' => 1, 'name' => 'Item', 'price' => 500, 'quantity' => -2]],
    'a negative price' => [['id' => 1, 'name' => 'Item', 'price' => -500, 'quantity' => 1]],
    'a condition that is not valid' => [['id' => 1, 'name' => 'Item', 'price' => 500, 'quantity' => 1, 'conditions' => [['name' => 'Sale', 'type' => 'sale', 'value' => '-5.50']]]],
]);

test('updating a field an item does not have is rejected', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);

    expect(fn () => $this->cart->update(455, ['colour' => 'blue']))
        ->toThrow(InvalidItemException::class, 'An item has no [colour] to update');

    expect($this->cart->get(455)->toArray())->not->toHaveKey('colour');
});

test('the id of an item cannot be updated', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2);

    expect(fn () => $this->cart->update(455, ['id' => 456]))->toThrow(InvalidItemException::class);

    expect($this->cart->items()->keys()->all())->toBe([455]);
});

test('updating an item that is not in the cart does nothing', function () {
    expect($this->cart->update(999, ['name' => 'Ghost']))->toBeFalse();
    expect($this->cart->isEmpty())->toBeTrue();
});

test('a condition added to an item is kept alongside the one it already has', function () {
    $this->cart->add(455, 'Sample Item', 10000, 1, [], sale());

    $this->cart->addItemCondition(455, sale('Clearance', '-500'));

    expect(array_map(fn (Condition $c) => $c->name, $this->cart->get(455)->conditions))->toBe(['Sale', 'Clearance']);
    expect($this->cart->get(455)->total())->toBe(8500);
});

test('an item can be associated with a model instance', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2)->associate(new MockProduct);

    expect($this->cart->get(455)->associatedModel)->toBe(MockProduct::class);
});

test('adding an id already in the cart keeps its model when none is given', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2, [], [], MockProduct::class);
    $this->cart->add(455, 'Sample Item', 10099, 1);

    expect($this->cart->get(455)->quantity)->toBe(3);
    expect($this->cart->get(455)->associatedModel)->toBe(MockProduct::class);
});

test('items serialise to arrays for Livewire, Inertia and JSON', function () {
    $this->cart->add(455, 'Sample Item', 10099, 2, ['size' => 'L']);

    $expected = ['id' => 455, 'name' => 'Sample Item', 'price' => 10099, 'quantity' => 2, 'attributes' => ['size' => 'L'], 'conditions' => []];

    expect($this->cart->items()->toArray())->toBe([455 => $expected]);
    expect(json_decode(json_encode($this->cart->items()), true))->toBe(['455' => $expected]);
});
