<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

/**
 * Amounts are integers in the currency's minor unit, such as cents.
 *
 * @internal
 */
final class Money
{
    public const MAX_AMOUNT = 999_999_999_999_999;

    /**
     * @param  int  $amount  Zero or more.
     * @param  string  $percent  Unsigned decimal, such as "12.5".
     */
    public static function percentageOf(int $amount, string $percent): int
    {
        [$whole, $fraction] = array_pad(explode('.', $percent, 2), 2, '');

        $numerator = (int) ($whole.$fraction);
        $denominator = 100 * 10 ** strlen($fraction);

        // Whole multiples of the denominator are split off first so the multiplication cannot overflow.
        $wholePart = intdiv($amount, $denominator) * $numerator;
        $remainder = $amount % $denominator;

        return $wholePart + intdiv(2 * $remainder * $numerator + $denominator, 2 * $denominator);
    }

    public static function multiply(int $amount, int|float $quantity): int
    {
        if (is_int($quantity)) {
            return $amount * $quantity;
        }

        return (int) round($amount * $quantity);
    }
}
