<?php

use Wearepixel\Cart\Money;

test('a percentage of an amount is rounded half away from zero', function (int $amount, string $percent, int $expected) {
    expect(Money::percentageOf($amount, $percent))->toBe($expected);
})->with([
    'whole result' => [10000, '10', 1000],
    'fractional percent' => [10000, '12.5', 1250],
    'rounds down below half' => [333, '10', 33],
    'rounds up at exactly half' => [1005, '10', 101],
    'rounds up above half' => [1999, '15', 300],
    'another exact half' => [1015, '10', 102],
    'small amount at half' => [35, '30', 11],
    'four decimal places' => [10000, '0.0125', 1],
    'zero percent' => [10000, '0', 0],
    'zero amount' => [0, '10', 0],
    'large amount' => [999_999_999_999, '33.3333', 333_333_000_000],
]);

test('multiplying by a whole quantity is exact', function () {
    expect(Money::multiply(1999, 3))->toBe(5997);
});

test('multiplying by a fractional quantity rounds half away from zero', function (int $amount, float $quantity, int $expected) {
    expect(Money::multiply($amount, $quantity))->toBe($expected);
})->with([
    [1000, 7.8, 7800],
    [999, 0.5, 500],
    [333, 1.5, 500],
    [101, 0.1, 10],
]);

test('a percentage of a very large amount does not overflow', function () {
    expect(Money::percentageOf(100_000_000_000_000, '12.3456'))->toBe(12_345_600_000_000);
    expect(Money::percentageOf(999_999_999_999_999, '9999.9999'))->toBe(99_999_998_999_999_900);
});
