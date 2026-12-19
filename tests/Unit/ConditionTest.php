<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\ConditionTarget;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

test('a percentage condition is built from a number', function (int|float|string $percent, int $expected, string $value) {
    $condition = Condition::percentage('Sale', $percent);

    expect($condition->isPercentage)->toBeTrue();
    expect($condition->value)->toBe($value);
    expect($condition->apply(10000))->toBe($expected);
})->with([
    'a whole number off' => [-10, 9000, '-10%'],
    'a whole number added' => [10, 11000, '10%'],
    'a float' => [-12.5, 8750, '-12.5%'],
    'a float carrying binary noise' => [0.1 + 0.2, 10030, '0.3%'],
    'a string' => ['-12.5', 8750, '-12.5%'],
    'a string with a percent sign' => ['-12.5%', 8750, '-12.5%'],
]);

test('a percentage with more than four decimal places is rejected', function (float|string $percent) {
    expect(fn () => Condition::percentage('Sale', $percent))->toThrow(InvalidConditionException::class);
})->with([
    'a float' => [1.23456],
    'a string' => ['1.23456'],
    'not a number' => [NAN],
]);

test('a fixed condition is built from minor units', function () {
    expect(Condition::fixed('Shipping', 1000)->apply(10000))->toBe(11000);
    expect(Condition::fixed('Gift card', -2500)->apply(10000))->toBe(7500);
    expect(Condition::fixed('Gift card', -2500)->isDiscount)->toBeTrue();
    expect(Condition::fixed('Gift card', -2500)->isPercentage)->toBeFalse();
});

test('a condition has typed defaults', function () {
    $condition = Condition::fixed('Shipping', 1000);

    expect($condition->name)->toBe('Shipping');
    expect($condition->type)->toBe(Condition::DEFAULT_TYPE);
    expect($condition->target)->toBe(ConditionTarget::Subtotal);
    expect($condition->order)->toBe(0);
    expect($condition->minimum)->toBeNull();
    expect($condition->maximum)->toBeNull();
    expect($condition->appliesTo)->toBeNull();
    expect($condition->attributes)->toBe([]);
});

test('each setter returns a new condition and leaves the original alone', function () {
    $original = Condition::percentage('Sale', -10);

    $changed = $original
        ->type('sale')
        ->onTotal()
        ->order(3)
        ->minimum(5000)
        ->maximum(90000)
        ->forFirst(2)
        ->attributes(['label' => 'Summer']);

    expect($changed->toArray())->toBe([
        'name' => 'Sale',
        'type' => 'sale',
        'target' => 'total',
        'value' => '-10%',
        'order' => 3,
        'minimum' => 5000,
        'maximum' => 90000,
        'applies_to' => 2,
        'attributes' => ['label' => 'Summer'],
    ]);

    expect($original->toArray())->toBe([
        'name' => 'Sale',
        'type' => 'condition',
        'target' => 'subtotal',
        'value' => '-10%',
        'order' => 0,
    ]);
});

test('a condition cannot be changed from outside', function () {
    $condition = Condition::percentage('Sale', -10);

    expect(fn () => $condition->order = 5)->toThrow(Error::class);
    expect(fn () => $condition->value = '-90%')->toThrow(Error::class);
    expect($condition->apply(10000))->toBe(9000);
});

test('a condition survives being turned into an array and back', function () {
    $condition = Condition::percentage('Sale', -12.5)
        ->type('sale')
        ->onTotal()
        ->order(2)
        ->minimum(100)
        ->forFirst(1)
        ->attributes(['label' => 'Summer']);

    expect(Condition::fromArray($condition->toArray()))->toEqual($condition);
    expect(json_decode(json_encode($condition), true))->toBe($condition->toArray());
});

test('array data that is not a condition is rejected', function (array $data) {
    expect(fn () => Condition::fromArray($data))->toThrow(InvalidConditionException::class);
})->with([
    'no name' => [['value' => '-10%']],
    'no value' => [['name' => 'Sale']],
    'an empty type' => [['name' => 'Sale', 'value' => '-10%', 'type' => '']],
    'a target that does not exist' => [['name' => 'Sale', 'value' => '-10%', 'target' => 'item']],
    'a float minimum' => [['name' => 'Sale', 'value' => '-10%', 'minimum' => 10.5]],
    'a string order' => [['name' => 'Sale', 'value' => '-10%', 'order' => '2']],
    'a negative applies_to' => [['name' => 'Sale', 'value' => '-10%', 'applies_to' => -1]],
    'attributes that are not an array' => [['name' => 'Sale', 'value' => '-10%', 'attributes' => 'Summer']],
]);

test('a minimum and maximum decide whether a condition applies to an amount', function () {
    $condition = Condition::percentage('Sale', -10)->minimum(5000)->maximum(10000);

    expect($condition->appliesToAmount(4999))->toBeFalse();
    expect($condition->appliesToAmount(5000))->toBeTrue();
    expect($condition->appliesToAmount(10000))->toBeTrue();
    expect($condition->appliesToAmount(10001))->toBeFalse();
});

describe('on a cart', function () {
    beforeEach(function () {
        $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
        $events->shouldReceive('dispatch', 'until');

        $this->cart = new Cart(new SessionDriver(new SessionMock), $events, 'SAMPLESESSIONKEY', 'shopping');
        $this->cart->add(1, 'Sample Item', 10000, 1);
    });

    test('conditions apply to the subtotal first and then to the total', function () {
        $this->cart->condition([
            Condition::fixed('Shipping', 1000)->onTotal(),
            Condition::percentage('Sale', -10),
        ]);

        expect($this->cart->subtotal())->toBe(9000);
        expect($this->cart->total())->toBe(10000);
        expect($this->cart->conditionValue('Sale'))->toBe(1000);
        expect($this->cart->conditionValue('Shipping'))->toBe(1000);
    });

    test('conditions with no order apply in the order they were added', function () {
        $this->cart->condition(Condition::percentage('Half off', -50));
        $this->cart->condition(Condition::fixed('Fee', 1000));

        expect($this->cart->conditions()->map(fn (Condition $c) => $c->order)->all())->toBe(['Half off' => 1, 'Fee' => 2]);
        expect($this->cart->subtotal())->toBe(6000);
    });

    test('an explicit order decides which condition applies first', function () {
        $this->cart->condition(Condition::percentage('Half off', -50)->order(2));
        $this->cart->condition(Condition::fixed('Fee', 1000)->order(1));

        expect($this->cart->subtotal())->toBe(5500);
    });

    test('the order decides even when storage hands the conditions back in another order', function () {
        $this->cart->condition(Condition::fixed('Fee', 1000)->order(1));
        $this->cart->condition(Condition::percentage('Half off', -50)->order(2));

        $driver = $this->cart->driver();
        $carts = $driver->get('SAMPLESESSIONKEY');
        $carts['shopping']['conditions'] = array_reverse($carts['shopping']['conditions'], preserve_keys: true);
        $driver->put('SAMPLESESSIONKEY', $carts);

        expect($this->cart->subtotal())->toBe(5500);
        expect($this->cart->conditions()->keys()->all())->toBe(['Fee', 'Half off']);
    });

    test('a condition with no order goes after one ordered last', function () {
        $this->cart->condition(Condition::fixed('Fee', 1000)->order(PHP_INT_MAX));
        $this->cart->condition(Condition::percentage('Half off', -50));

        expect($this->cart->conditions()->keys()->all())->toContain('Fee', 'Half off');
        expect($this->cart->subtotal())->toBe(5500);
    });

    test('stored data that is not a condition is left out', function () {
        $this->cart->condition(Condition::fixed('Fee', 1000));

        $driver = $this->cart->driver();
        $carts = $driver->get('SAMPLESESSIONKEY');
        $carts['shopping']['conditions'] += [
            'Old' => ['name' => 'Old', 'value' => '-50%', 'target' => 'item'],
            'Junk' => 'not a condition',
        ];
        $driver->put('SAMPLESESSIONKEY', $carts);

        expect($this->cart->conditions()->keys()->all())->toBe(['Fee']);
        expect($this->cart->total())->toBe(11000);
    });

    test('a condition is read back as the same condition', function () {
        $condition = Condition::percentage('Sale', -10)->type('sale')->onTotal()->order(4)->minimum(100);

        $this->cart->condition($condition);

        expect($this->cart->findCondition('Sale'))->toEqual($condition);
        expect($this->cart->conditionsOfType('sale')->keys()->all())->toBe(['Sale']);
        expect($this->cart->findCondition('Missing'))->toBeNull();
    });

    test('only Condition objects are accepted', function () {
        expect(fn () => $this->cart->condition([['name' => 'Sale', 'value' => '-10%']]))
            ->toThrow(InvalidConditionException::class);

        expect(fn () => $this->cart->add(2, 'Other Item', 500, 1, [], [['name' => 'Sale', 'value' => '-10%']]))
            ->toThrow(InvalidConditionException::class);

        expect($this->cart->conditions())->toBeEmpty();
        expect($this->cart->has(2))->toBeFalse();
    });
});
