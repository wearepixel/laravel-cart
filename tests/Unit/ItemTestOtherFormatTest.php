<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

    $this->cart = new Cart(
        new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'),
        $events,
        'shopping',
        require (__DIR__.'/../Helpers/ConfigMockOtherFormat.php')
    );
});

afterEach(function () {
    Mockery::close();
});

test('item get sum price using property', function () {
    $this->cart->add(455, 'Sample Item', 100.99, 2, []);

    $item = $this->cart->get(455);

    expect($item->getPriceSum())->toEqual('201.98', 'Item summed price should be 201.98');
});

test('item get sum price using array style', function () {
    $this->cart->add(455, 'Sample Item', 100.99, 2, []);

    $item = $this->cart->get(455);

    expect($item->getPriceSum())->toEqual('201.98', 'Item summed price should be 201.98');
});

test('amounts are not rounded when format_numbers is off', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

    $this->cart = new Cart(
        new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'),
        $events,
        'shopping',
        ['format_numbers' => false, 'decimals' => 0, 'round_mode' => 'down']
    );

    $this->cart->add(1, 'Sample Item', 10.49, 1);
    $this->cart->add(2, 'Another Item', 0.40, 1);

    expect($this->cart->getSubTotal())->toEqual(10.89);
    expect($this->cart->getSubTotalWithoutConditions())->toEqual(10.89);
    expect($this->cart->getTotal())->toEqual(10.89);
    expect($this->cart->get(1)->getPriceWithConditions())->toEqual(10.49);
    expect($this->cart->get(1)->getPriceSumWithConditions())->toEqual(10.49);
});
