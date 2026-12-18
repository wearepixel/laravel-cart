<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

use Wearepixel\Cart\Exceptions\InvalidConditionException;
use Wearepixel\Cart\Helpers\Helpers;
use Wearepixel\Cart\Validators\CartConditionValidator;

class CartCondition
{
    private const VALUE_PATTERN = '/^\s*([+-]?)\s*(\d+)(?:\.(\d+))?\s*(%?)\s*$/';

    private const MAX_PERCENTAGE_DECIMALS = 4;

    private const MAX_PERCENTAGE_DIGITS = 4;

    private const MAX_FIXED_DIGITS = 15;

    private array $args;

    private int $calculatedValue = 0;

    /**
     * @param  array  $args  name, type and value are required. A value is either a fixed amount in
     *                       minor units ("-500", 500) or a percentage ("-10%", "12.5%").
     *
     * @throws InvalidConditionException
     */
    public function __construct(array $args)
    {
        if (Helpers::isMultiArray($args)) {
            throw new InvalidConditionException('Multi dimensional array is not supported.');
        }

        $this->validate($args);

        $this->args = $args;
    }

    /**
     * Item conditions do not need a target.
     */
    public function getTarget(): string
    {
        return $this->args['target'] ?? '';
    }

    public function getName(): string
    {
        return $this->args['name'];
    }

    public function getType(): string
    {
        return $this->args['type'];
    }

    public function getMinimum(): ?int
    {
        return $this->args['minimum'] ?? null;
    }

    public function getMaximum(): ?int
    {
        return $this->args['maximum'] ?? null;
    }

    public function getAppliesToQuantity(): ?int
    {
        return isset($this->args['applies_to']) ? (int) $this->args['applies_to'] : null;
    }

    public function getAttributes(): array
    {
        return $this->args['attributes'] ?? [];
    }

    public function getValue(): int|string
    {
        return $this->args['value'];
    }

    public function setValue(int|string $value): void
    {
        $this->parseValue($value);

        $this->args['value'] = $value;
    }

    public function setOrder(int $order = 1): void
    {
        $this->args['order'] = $order;
    }

    public function getOrder(): int
    {
        return isset($this->args['order']) && is_numeric($this->args['order']) ? (int) $this->args['order'] : 0;
    }

    /**
     * @return int The amount after the condition, never below zero.
     */
    public function applyCondition(int $amount): int
    {
        $value = $this->parseValue($this->getValue());

        $change = $value['percentage']
            ? Money::percentageOf($amount, $value['magnitude'])
            : (int) $value['magnitude'];

        if ($value['subtract']) {
            $change = min($change, $amount);
        }

        $this->calculatedValue = $change;

        return $value['subtract'] ? $amount - $change : $amount + $change;
    }

    /**
     * The unsigned amount the condition adds or removes, which is never more than there is to remove.
     * Without an amount, the one from the last calculation.
     */
    public function getCalculatedValue(?int $amount = null): int
    {
        if ($amount !== null) {
            $this->applyCondition($amount);
        }

        return $this->calculatedValue;
    }

    public function toArray(): array
    {
        return $this->args;
    }

    /**
     * @throws InvalidConditionException
     */
    protected function validate(array $args): void
    {
        $validator = CartConditionValidator::make($args, [
            'name' => 'required',
            'type' => 'required',
            'value' => 'required',
        ]);

        if ($validator->fails()) {
            throw new InvalidConditionException($validator->messages()->first());
        }

        $this->parseValue($args['value']);

        foreach (['minimum', 'maximum'] as $limit) {
            if (isset($args[$limit]) && ! is_int($args[$limit])) {
                throw new InvalidConditionException("The {$limit} must be an integer in minor units, such as 5000 for 50.00.");
            }
        }
    }

    /**
     * @return array{percentage: bool, subtract: bool, magnitude: string}
     *
     * @throws InvalidConditionException
     */
    private function parseValue(mixed $value): array
    {
        $isIntegerOrString = is_int($value) || is_string($value);

        if (! $isIntegerOrString || preg_match(self::VALUE_PATTERN, (string) $value, $matches) !== 1) {
            throw new InvalidConditionException(
                'The condition value ['.(is_scalar($value) ? $value : gettype($value)).'] is not valid. '
                .'Use an integer in minor units such as -500, or a percentage such as "-10%".'
            );
        }

        [, $sign, $whole, $fraction, $percent] = $matches;

        $isPercentage = $percent === '%';

        if (! $isPercentage && $fraction !== '') {
            throw new InvalidConditionException(
                "The condition value [{$value}] is not valid. A fixed amount is an integer in minor units, such as -500 for 5.00 off."
            );
        }

        if (strlen($fraction) > self::MAX_PERCENTAGE_DECIMALS) {
            throw new InvalidConditionException(
                "The condition value [{$value}] is not valid. A percentage has at most ".self::MAX_PERCENTAGE_DECIMALS.' decimal places.'
            );
        }

        if (strlen($whole) > ($isPercentage ? self::MAX_PERCENTAGE_DIGITS : self::MAX_FIXED_DIGITS)) {
            throw new InvalidConditionException("The condition value [{$value}] is not valid. It is too large.");
        }

        return [
            'percentage' => $isPercentage,
            'subtract' => $sign === '-',
            'magnitude' => $fraction === '' ? $whole : "{$whole}.{$fraction}",
        ];
    }
}
