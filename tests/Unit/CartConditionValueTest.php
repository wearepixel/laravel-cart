<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

function conditionWithValue(mixed $value, array $extra = []): Condition
{
    return Condition::fromArray(['name' => 'Test', 'type' => 'test', 'target' => 'subtotal', 'value' => $value, ...$extra]);
}

test('a condition value is applied in minor units', function (mixed $value, int $expected) {
    expect(conditionWithValue($value)->apply(10000))->toBe($expected);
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

    expect($condition->apply(15000))->toBe(0);
    expect($condition->amountFor(15000))->toBe(15000);
    expect($condition->amountFor(0))->toBe(0);
});

test('a percentage that lands on half a minor unit rounds up', function () {
    $condition = conditionWithValue('-10%');

    expect($condition->apply(1005))->toBe(904);
    expect($condition->amountFor(1005))->toBe(101);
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

test('a minimum or maximum that is not an integer is rejected', function (string $limit) {
    expect(fn () => conditionWithValue('-10%', [$limit => 100.0]))
        ->toThrow(InvalidConditionException::class, "The {$limit} of a condition must be a whole number");
})->with(['minimum', 'maximum']);

test('each condition is rounded as it is applied, so the parts add up to the total', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $cart = new Cart(new SessionDriver(new SessionMock), $events, 'SAMPLESESSIONKEY', 'shopping');

    $cart->add(1, 'Sample Item', 13724, 1);
    $cart->condition(Condition::percentage('Tax', 10)->type('tax')->onTotal()->order(1));
    $cart->condition(Condition::percentage('Surcharge', 1.99)->type('fee')->onTotal()->order(2));

    $tax = $cart->conditionValue('Tax');
    $surcharge = $cart->conditionValue('Surcharge');

    expect($tax)->toBe(1372);
    expect($surcharge)->toBe(300);
    expect($cart->total())->toBe(13724 + $tax + $surcharge);
});

test('amounts are integers', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $cart = new Cart(new SessionDriver(new SessionMock), $events, 'SAMPLESESSIONKEY', 'shopping');

    $cart->add(1, 'Sample Item', 1049, 1, [], Condition::percentage('Sale', -15)->type('sale'));
    $cart->add(2, 'Another Item', 40, 3);
    $cart->condition(Condition::percentage('Tax', 10)->type('tax'));

    expect($cart->get(1)->subtotal())->toBe(1049);
    expect($cart->get(1)->unitPrice())->toBe(892);
    expect($cart->get(1)->total())->toBe(892);
    expect($cart->subtotalWithoutConditions())->toBe(1169);
    expect($cart->subtotal())->toBe(1113);
    expect($cart->total())->toBe(1113);
});

test('a calculated condition value is the amount the condition changed the cart by', function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $cart = new Cart(new SessionDriver(new SessionMock), $events, 'SAMPLESESSIONKEY', 'shopping');

    $cart->add(1, 'Sample Item', 10000, 1, [], Condition::percentage('Sale', -50)->type('sale'));
    $cart->condition(Condition::fixed('Shipping', 1000)->type('shipping')->onTotal()->order(1));
    $cart->condition(Condition::percentage('Tax', 10)->type('tax')->order(2));
    $cart->condition(Condition::percentage('Big Spender', -10)->type('promo')->order(3)->minimum(50000));

    expect($cart->subtotal())->toBe(5500);
    expect($cart->total())->toBe(6500);

    expect($cart->conditionValue('Tax'))->toBe(500);
    expect($cart->conditionValue('Shipping'))->toBe(1000);
    expect($cart->conditionValue('Big Spender'))->toBe(0);
    expect($cart->conditionValue('Unknown'))->toBe(0);
});
