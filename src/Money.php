<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use NumberFormatter;
use RuntimeException;
use Wearepixel\Cart\Exceptions\AmountTooLargeException;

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

        return self::whole($wholePart + intdiv(2 * $remainder * $numerator + $denominator, 2 * $denominator));
    }

    public static function multiply(int $amount, int|float $quantity): int
    {
        if (is_int($quantity)) {
            return self::whole($amount * $quantity);
        }

        $product = round($amount * $quantity);

        if (abs($product) >= PHP_INT_MAX) {
            throw new AmountTooLargeException('The amount is too large to calculate with.');
        }

        return (int) $product;
    }

    /**
     * Integer arithmetic that overflows gives a float, which is no longer exact.
     *
     * @throws AmountTooLargeException
     */
    public static function whole(int|float $amount): int
    {
        if (is_float($amount)) {
            throw new AmountTooLargeException('The amount is too large to calculate with.');
        }

        return $amount;
    }

    public static function format(int $amount, string $currency, string $locale): string
    {
        if (! class_exists(NumberFormatter::class)) {
            throw new RuntimeException('Cart::format() needs the intl PHP extension, or a formatter set with Cart::formatUsing().');
        }

        $formatter = new NumberFormatter("{$locale}@currency={$currency}", NumberFormatter::CURRENCY);

        $minorUnitDigits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return $formatter->formatCurrency($amount / 10 ** $minorUnitDigits, $currency);
    }
}
