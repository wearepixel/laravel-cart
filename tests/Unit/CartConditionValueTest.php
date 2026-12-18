<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartCondition;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

function conditionWithValue(mixed $value, array $extra = []): CartCondition
{
    return new CartCondition(['name' => 'Test', 'type' => 'test', 'target' => 'subtotal', 'value' => $value, ...$extra]);
}

test('a condition value is applied in minor units', function (mixed $value, int $expected) {
    expect(conditionWithValue($value)->applyCondition(10000))->toBe($expected);
})->with([
    'fixed amount off' => ['-500', 9500],
    'fixed amount added with a sign' => ['+500', 10500],
    'fixed amount added without a sign' => ['500', 10500],
    'fixed amount as an integer' => [500, 10500],
    'negative integer' => [-500, 9500],
    'percentage off' => ['-10%', 9000],
    'percentage added' => ['10%', 11000],
    'fractional percentage' => ['12.5%', 11250],
    'more than the amount' => ['-20000', 0],
]);

test('a discount larger than the amount only takes what is there', function () {
    $condition = conditionWithValue('-20000');

    expect($condition->applyCondition(15000))->toBe(0);
    expect($condition->getCalculatedValue())->toBe(15000);
    expect($condition->getCalculatedValue(0))->toBe(0);
});

test('a percentage that lands on half a minor unit rounds up', function () {
    $condition = conditionWithValue('-10%');

    expect($condition->applyCondition(1005))->toBe(904);
    expect($condition->getCalculatedValue())->toBe(101);
});

test('a condition value that is not in minor units is rejected', function (mixed $value) {
    expect(fn () => conditionWithValue($value))->toThrow(InvalidConditionException::class, 'is not valid');
})->with([
    'a decimal fixed amount' => ['-5.00'],
    'a float' => [5.5],
    'a float with no fraction' => [5.0],
    'a percentage with too many decimals' => ['1.23456%'],
    'text' => ['ten percent'],
    'two signs' => ['+-5'],
]);

test('setValue rejects a value that is not in minor units and keeps the old one', function () {
    $condition = conditionWithValue('-500');

    expect(fn () => $condition->setValue('-5.00'))->toThrow(InvalidConditionException::class);
    expect($condition->getValue())->toBe('-500');
});

test('a minimum or maximum that is not an integer is rejected', function (string $limit) {
    expect(fn () => conditionWithValue('-10%', [$limit => 100.0]))
        ->toThrow(InvalidConditionException::class, "The {$limit} must be an integer in minor units");
})->with(['minimum', 'maximum']);

test('each condition is rounded as it is applied, so the parts add up to the total', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

    $cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), $events, 'shopping');

    $cart->add(1, 'Sample Item', 13724, 1);
    $cart->condition(new CartCondition(['name' => 'Tax', 'type' => 'tax', 'target' => 'total', 'value' => '10%', 'order' => 1]));
    $cart->condition(new CartCondition(['name' => 'Surcharge', 'type' => 'fee', 'target' => 'total', 'value' => '1.99%', 'order' => 2]));

    $tax = $cart->getCalculatedValueForCondition('Tax');
    $surcharge = $cart->getCalculatedValueForCondition('Surcharge');

    expect($tax)->toBe(1372);
    expect($surcharge)->toBe(300);
    expect($cart->getTotal())->toBe(13724 + $tax + $surcharge);
});

test('amounts are integers', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

    $cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), $events, 'shopping');

    $cart->add(1, 'Sample Item', 1049, 1, [], new CartCondition(['name' => 'Sale', 'type' => 'sale', 'value' => '-15%']));
    $cart->add(2, 'Another Item', 40, 3);
    $cart->condition(new CartCondition(['name' => 'Tax', 'type' => 'tax', 'target' => 'subtotal', 'value' => '10%']));

    expect($cart->get(1)->getPriceSum())->toBe(1049);
    expect($cart->get(1)->getPriceWithConditions())->toBe(892);
    expect($cart->get(1)->getPriceSumWithConditions())->toBe(892);
    expect($cart->getSubTotalWithoutConditions())->toBe(1169);
    expect($cart->getSubTotal())->toBe(1113);
    expect($cart->getTotal())->toBe(1113);
});

test('a calculated condition value is the amount the condition changed the cart by', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

    $cart = new Cart(new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'), $events, 'shopping');

    $cart->add(1, 'Sample Item', 10000, 1, [], new CartCondition(['name' => 'Sale', 'type' => 'sale', 'value' => '-50%']));
    $cart->condition(new CartCondition(['name' => 'Shipping', 'type' => 'shipping', 'target' => 'total', 'value' => '+1000', 'order' => 1]));
    $cart->condition(new CartCondition(['name' => 'Tax', 'type' => 'tax', 'target' => 'subtotal', 'value' => '10%', 'order' => 2]));
    $cart->condition(new CartCondition(['name' => 'Big Spender', 'type' => 'promo', 'target' => 'subtotal', 'value' => '-10%', 'minimum' => 50000, 'order' => 3]));

    expect($cart->getSubTotal())->toBe(5500);
    expect($cart->getTotal())->toBe(6500);

    expect($cart->getCalculatedValueForCondition('Tax'))->toBe(500);
    expect($cart->getCalculatedValueForCondition('Shipping'))->toBe(1000);
    expect($cart->getCalculatedValueForCondition('Big Spender'))->toBe(0);
    expect($cart->getCalculatedValueForCondition('Unknown'))->toBe(0);
});
