<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Wearepixel\Cart\Exceptions\InvalidConditionException;

/**
 * A discount, tax, fee or other adjustment to an item or to the cart.
 *
 * @implements Arrayable<string, mixed>
 */
final class Condition implements Arrayable, JsonSerializable
{
    public const DEFAULT_TYPE = 'condition';

    private const VALUE_PATTERN = '/^\s*([+-]?)\s*(\d+)(?:\.(\d+))?\s*(%?)\s*$/';

    private const MAX_PERCENTAGE_DECIMALS = 4;

    private const MAX_PERCENTAGE_DIGITS = 4;

    private const MAX_FIXED_DIGITS = 15;

    private const FLOAT_NOISE = 1e-9;

    /**
     * "-10%", "12.5%", "-500" or "500". A fixed amount is in minor units.
     */
    public string $value {
        get => ($this->isDiscount ? '-' : '').$this->magnitude.($this->isPercentage ? '%' : '');
    }

    /**
     * @param  string  $magnitude  Unsigned: a decimal percentage, or a whole number of minor units.
     * @param  array<string, mixed>  $attributes
     */
    private function __construct(
        public private(set) string $name,
        private string $magnitude,
        public private(set) bool $isPercentage,
        public private(set) bool $isDiscount,
        public private(set) string $type = self::DEFAULT_TYPE,
        public private(set) ConditionTarget $target = ConditionTarget::Subtotal,
        public private(set) int $order = 0,
        public private(set) ?int $minimum = null,
        public private(set) ?int $maximum = null,
        public private(set) ?int $appliesTo = null,
        public private(set) array $attributes = [],
    ) {
        if ($name === '') {
            throw new InvalidConditionException('A condition needs a name.');
        }

        if ($type === '') {
            throw new InvalidConditionException('A condition needs a type.');
        }

        if ($appliesTo !== null && $appliesTo < 0) {
            throw new InvalidConditionException('A condition cannot apply to fewer than zero units.');
        }
    }

    /**
     * @param  int|float|string  $percent  -10 takes 10% off, 10 adds 10%. Up to four decimal places.
     *
     * @throws InvalidConditionException
     */
    public static function percentage(string $name, int|float|string $percent): self
    {
        if (is_float($percent)) {
            $percent = self::floatToDecimal($percent);
        }

        return self::fromValue($name, rtrim((string) $percent, " %\t").'%');
    }

    /**
     * @param  int  $amount  In minor units. -500 takes 5.00 off, 500 adds 5.00.
     *
     * @throws InvalidConditionException
     */
    public static function fixed(string $name, int $amount): self
    {
        return self::fromValue($name, $amount);
    }

    /**
     * For conditions kept in config or a database. Needs name and value; the value is a string such as
     * "-10%" for a percentage, or minor units such as "-500" or 500 for a fixed amount.
     *
     * @param  array{name?: mixed, value?: mixed, type?: mixed, target?: mixed, order?: mixed, minimum?: mixed, maximum?: mixed, applies_to?: mixed, attributes?: mixed}  $data
     *
     * @throws InvalidConditionException
     */
    public static function fromArray(array $data): self
    {
        foreach (['minimum', 'maximum', 'applies_to', 'order'] as $key) {
            if (isset($data[$key]) && ! is_int($data[$key])) {
                throw new InvalidConditionException("The {$key} of a condition must be a whole number.");
            }
        }

        $name = $data['name'] ?? '';
        $type = $data['type'] ?? self::DEFAULT_TYPE;
        $target = $data['target'] ?? '';
        $attributes = $data['attributes'] ?? [];

        if (! is_string($name) || ! is_string($type) || ! is_string($target) || ! is_array($attributes)) {
            throw new InvalidConditionException('The condition is not valid.');
        }

        return self::fromValue($name, $data['value'] ?? null)->with([
            'type' => $type,
            'target' => $target === '' ? ConditionTarget::Subtotal : (ConditionTarget::tryFrom($target)
                ?? throw new InvalidConditionException("The condition target [{$target}] is not valid. Use subtotal or total.")),
            'order' => $data['order'] ?? 0,
            'minimum' => $data['minimum'] ?? null,
            'maximum' => $data['maximum'] ?? null,
            'appliesTo' => $data['applies_to'] ?? null,
            'attributes' => $attributes,
        ]);
    }

    /**
     * A label for grouping, such as "tax", "coupon" or "shipping".
     */
    public function type(string $type): self
    {
        return $this->with(['type' => $type]);
    }

    public function onSubtotal(): self
    {
        return $this->with(['target' => ConditionTarget::Subtotal]);
    }

    public function onTotal(): self
    {
        return $this->with(['target' => ConditionTarget::Total]);
    }

    /**
     * Conditions with the same target apply from the lowest order to the highest.
     */
    public function order(int $order): self
    {
        return $this->with(['order' => $order]);
    }

    /**
     * Only applies when the amount it would change is at least this, in minor units.
     */
    public function minimum(?int $minimum): self
    {
        return $this->with(['minimum' => $minimum]);
    }

    /**
     * Only applies when the amount it would change is at most this, in minor units.
     */
    public function maximum(?int $maximum): self
    {
        return $this->with(['maximum' => $maximum]);
    }

    /**
     * On an item, only applies to this many units of its quantity.
     */
    public function forFirst(?int $units): self
    {
        return $this->with(['appliesTo' => $units]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function attributes(array $attributes): self
    {
        return $this->with(['attributes' => $attributes]);
    }

    /**
     * The unsigned amount the condition adds to or removes from the given amount.
     * A discount never removes more than there is.
     */
    public function amountFor(int $amount): int
    {
        $change = $this->isPercentage
            ? Money::percentageOf($amount, $this->magnitude)
            : (int) $this->magnitude;

        return $this->isDiscount ? min($change, $amount) : $change;
    }

    public function apply(int $amount): int
    {
        $change = $this->amountFor($amount);

        return $this->isDiscount ? $amount - $change : Money::whole($amount + $change);
    }

    public function appliesToAmount(int $amount): bool
    {
        return ($this->minimum === null || $this->minimum <= $amount)
            && ($this->maximum === null || $this->maximum >= $amount);
    }

    /**
     * @return array<string, mixed> The shape fromArray() reads.
     */
    public function toArray(): array
    {
        return array_filter([
            'name' => $this->name,
            'type' => $this->type,
            'target' => $this->target->value,
            'value' => $this->value,
            'order' => $this->order,
            'minimum' => $this->minimum,
            'maximum' => $this->maximum,
            'applies_to' => $this->appliesTo,
            'attributes' => $this->attributes ?: null,
        ], fn ($value) => $value !== null);
    }

    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        return new self(...[
            'name' => $this->name,
            'magnitude' => $this->magnitude,
            'isPercentage' => $this->isPercentage,
            'isDiscount' => $this->isDiscount,
            'type' => $this->type,
            'target' => $this->target,
            'order' => $this->order,
            'minimum' => $this->minimum,
            'maximum' => $this->maximum,
            'appliesTo' => $this->appliesTo,
            'attributes' => $this->attributes,
            ...$changes,
        ]);
    }

    /**
     * @throws InvalidConditionException
     */
    private static function fromValue(string $name, mixed $value): self
    {
        $isIntegerOrString = is_int($value) || is_string($value);

        if (! $isIntegerOrString || preg_match(self::VALUE_PATTERN, (string) $value, $matches) !== 1) {
            throw new InvalidConditionException(
                'The condition value ['.(is_scalar($value) ? $value : gettype($value)).'] is not valid. '
                .'Use a whole number of minor units such as -500, or a percentage such as "-10%".'
            );
        }

        [, $sign, $whole, $fraction, $percent] = $matches;

        $isPercentage = $percent === '%';

        if (! $isPercentage && $fraction !== '') {
            throw new InvalidConditionException(
                "The condition value [{$value}] is not valid. A fixed amount is a whole number of minor units, such as -500 for 5.00 off."
            );
        }

        if (strlen($fraction) > self::MAX_PERCENTAGE_DECIMALS) {
            throw new InvalidConditionException(
                "The condition value [{$value}] is not valid. A percentage has at most ".self::MAX_PERCENTAGE_DECIMALS.' decimal places.'
            );
        }

        $whole = ltrim($whole, '0') ?: '0';

        if (strlen($whole) > ($isPercentage ? self::MAX_PERCENTAGE_DIGITS : self::MAX_FIXED_DIGITS)) {
            throw new InvalidConditionException("The condition value [{$value}] is not valid. It is too large.");
        }

        $fraction = rtrim($fraction, '0');

        return new self(
            name: $name,
            magnitude: $fraction === '' ? $whole : "{$whole}.{$fraction}",
            isPercentage: $isPercentage,
            isDiscount: $sign === '-',
        );
    }

    /**
     * @throws InvalidConditionException
     */
    private static function floatToDecimal(float $percent): string
    {
        if (! is_finite($percent)) {
            throw new InvalidConditionException('A percentage must be a finite number.');
        }

        $decimal = number_format($percent, self::MAX_PERCENTAGE_DECIMALS, '.', '');

        if (abs((float) $decimal - $percent) > self::FLOAT_NOISE) {
            throw new InvalidConditionException(
                "The percentage [{$percent}] is not valid. A percentage has at most ".self::MAX_PERCENTAGE_DECIMALS.' decimal places.'
            );
        }

        return $decimal;
    }
}
