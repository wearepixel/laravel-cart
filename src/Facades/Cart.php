<?php

namespace Wearepixel\Cart\Facades;

use Illuminate\Support\Facades\Facade;
use Wearepixel\Cart\CartCollection;
use Wearepixel\Cart\CartItem;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\ConditionCollection;
use Wearepixel\Cart\Coupons\Coupon;
use Wearepixel\Cart\Drivers\Contracts\CartDriver;
use Wearepixel\Cart\Shipping\ShippingRate;
use Wearepixel\Cart\Tax\TaxRule;
use Wearepixel\Cart\Testing\CartFactory;

/**
 * @mixin \Wearepixel\Cart\Cart
 *
 * @method static CartDriver driver()
 * @method static CartFactory fake()
 * @method static void assertContains(int|string $id)
 * @method static void assertCount(int $count)
 * @method static void assertTotalQuantity(int|float $quantity)
 * @method static void assertSubtotal(int $amount)
 * @method static void assertTotal(int $amount)
 * @method static void assertConditionApplied(string $conditionName)
 * @method static void assertEmpty()
 * @method static void assertNotEmpty()
 * @method static string key()
 * @method static \Wearepixel\Cart\Cart forKey(string $key)
 * @method static \Wearepixel\Cart\Cart instance(string $name)
 * @method static string instanceName()
 * @method static list<string> instances()
 * @method static \Wearepixel\Cart\Cart merge(\Wearepixel\Cart\Cart $from)
 * @method static \Wearepixel\Cart\Cart absorb(\Wearepixel\Cart\Cart $from)
 * @method static CartItem|null get(int|string $itemId)
 * @method static bool has(int|string $itemId)
 * @method static \Wearepixel\Cart\Cart add(string|int|array $id, string|null $name = null, int|null $price = null, int|float|null $quantity = null, array $attributes = [], Condition|array $conditions = [], string|null $associatedModel = null)
 * @method static bool update(int|string $id, array $data)
 * @method static \Wearepixel\Cart\Cart addItemCondition(int|string $productId, Condition $itemCondition)
 * @method static bool remove(int|string $id)
 * @method static bool clear()
 * @method static bool clearItems()
 * @method static \Wearepixel\Cart\Cart condition(array|Condition $condition)
 * @method static \Wearepixel\Cart\Cart coupon(Coupon $coupon)
 * @method static \Wearepixel\Cart\Cart tax(TaxRule $taxRule)
 * @method static \Wearepixel\Cart\Cart shipping(ShippingRate $shippingRate)
 * @method static ConditionCollection conditions()
 * @method static ConditionCollection activeConditions()
 * @method static Condition|null findCondition(string $conditionName)
 * @method static ConditionCollection conditionsOfType(string $type)
 * @method static void removeConditionsOfType(string $type)
 * @method static void removeCondition(string $conditionName)
 * @method static bool removeItemCondition(int|string $itemId, string $conditionName)
 * @method static bool clearItemConditions(int|string $itemId)
 * @method static void clearConditions()
 * @method static void clearAllConditions()
 * @method static int subtotalWithoutConditions()
 * @method static int subtotal()
 * @method static int total()
 * @method static int conditionValue(string $conditionName)
 * @method static int|float quantity()
 * @method static CartCollection items()
 * @method static bool isEmpty()
 * @method static \Wearepixel\Cart\Cart associate(mixed $model)
 */
class Cart extends Facade
{
    // The cart is rebuilt for each request, so the facade must not hold on to one.
    protected static $cached = false;

    protected static function getFacadeAccessor(): string
    {
        return 'cart';
    }
}
