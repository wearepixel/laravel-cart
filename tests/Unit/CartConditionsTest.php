<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\Condition;
use Wearepixel\Cart\ConditionCollection;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch', 'until');

    $this->cart = new Cart(
        new SessionDriver(new SessionMock, 'SAMPLESESSIONKEY'),
        $events,
        'cart'
    );
});

afterEach(function () {
    Mockery::close();
});

describe('conditions', function () {
    test('can be completely cleared', function () {
        $siteWideDiscount = Condition::percentage('Site Wide Discount', -5)->type('discount')->onTotal();

        $giftCard = Condition::fixed('Gift Card', -2500)->type('gift_card')->onTotal();

        $itemCondition = Condition::percentage('Item Discount', -5)->type('discount');

        $item = [
            'id' => 1,
            'name' => 'Backpack',
            'price' => 16872,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$itemCondition],
        ];

        $this->cart->add($item);

        $this->cart->condition([$siteWideDiscount, $giftCard]);

        expect($this->cart->conditions()->count())->toEqual(2, 'Cart should have two conditions');
        expect($this->cart->get(1)->conditions)->toHaveCount(1, 'Cart should have one condition');

        $this->cart->clearAllConditions();

        expect($this->cart->conditions()->count())->toEqual(0, 'Cart should have no conditions now');
        expect($this->cart->get(1)->conditions)->toHaveCount(0, 'Cart items should have no conditions now');
    });

    test('can be converted to array', function () {
        $condition = Condition::percentage('Site Wide Discount', -5)->type('discount')->onTotal();

        $this->cart->condition($condition);

        $conditions = $this->cart->conditions()->toArray();

        expect($conditions)->toHaveCount(1, 'Cart should have one condition');
        expect($conditions['Site Wide Discount'])->toEqual([
            'name' => 'Site Wide Discount',
            'type' => 'discount',
            'target' => 'total',
            'value' => '-5%',
            'order' => 1,
        ]);
    });

    test('can be removed by name', function () {
        $conditionOne = Condition::percentage('5% Site Wide Sale', -5)->type('sale');

        $conditionTwo = Condition::fixed('Mother\'s Day Gift Pack', -2500)->type('promo');

        $this->cart->add([
            'id' => 1,
            'name' => 'Body Scrub Kit',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition([$conditionOne, $conditionTwo]);

        // let's very first the item has 2 conditions in it
        expect($this->cart->conditions())->toHaveCount(2, 'The item should have two conditions');

        // now let's remove a condition on that item using the condition name
        $this->cart->removeCondition('5% Site Wide Sale');

        // now we should have only 1 condition left on that item
        expect($this->cart->conditions())->toHaveCount(1, 'Item should have one condition left');
        expect($this->cart->conditions()->first()->name)->toEqual('Mother\'s Day Gift Pack');
    });
});

describe('cart level conditions', function () {
    test('can get conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        $condition = Condition::fixed('$5 Discount', -500)->type('tax');

        $this->cart->condition($condition);

        $conditions = $this->cart->conditions();

        expect($conditions)->toHaveCount(1, 'Cart should have one condition');
        expect($conditions)->toBeInstanceOf(ConditionCollection::class);
    });

    test('can get conditions by name', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        $conditionOne = Condition::fixed('$5 Discount', -500)->type('tax');

        $conditionTwo = Condition::percentage('5% Off', -5)->type('tax');

        $this->cart->condition($conditionOne);
        $this->cart->condition($conditionTwo);

        $conditions = $this->cart->conditions();

        expect($conditions)->toHaveCount(2, 'Cart should have two conditions');
        expect($conditions)->toBeInstanceOf(ConditionCollection::class);

        $condition = $this->cart->findCondition('5% Off');

        expect($condition)->toBeInstanceOf(Condition::class);
        expect($condition->name)->toEqual('5% Off');
        expect($condition->value)->toEqual('-5%');
    });

    test('can discount the subtotal by dollar amount', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = Condition::fixed('$5 Discount', -500)->type('tax');

        $this->cart->condition($condition);

        expect($this->cart->subtotal())->toEqual(12499);
        expect($this->cart->total())->toEqual(12499);
    });

    test('can discount the subtotal by percentage', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = Condition::percentage('5% Off', -5)->type('tax');

        $this->cart->condition($condition);

        expect($this->cart->subtotal())->toEqual(12349);
        expect($this->cart->total())->toEqual(12349);
    });

    test('can discount subtotal with multiple negative dollar conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax');

        $freeShipping = Condition::fixed('Free Shipping', -1000)->type('shipping');

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(11352, 'Cart should have sub total of 113.52');
        expect($this->cart->total())->toEqual(11352, 'Cart should have a total of 113.52');
    });

    test('can discount subtotal with multiple negative percent conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax');

        $freeShipping = Condition::percentage('Site Wide Discount', -1.99)->type('shipping');

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(12106, 'Cart should have sub total of 121.06');
        expect($this->cart->total())->toEqual(12106, 'Cart should have a total of 121.06');
    });

    test('can discount subtotal with multiple mixed conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax');

        $freeShipping = Condition::fixed('Free Shipping', -1000)->type('shipping');

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(11352, 'Cart should have sub total of 113.52');
        expect($this->cart->total())->toEqual(11352, 'Cart should have a total of 113.52');
    });

    test('can add to the subtotal by dollar amount', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes with Bundled Item',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = Condition::fixed('Bundled Item', 799)->type('bundled_item');

        $this->cart->condition($condition);

        expect($this->cart->subtotal())->toEqual(13798, 'Cart should have sub total of 137.98');
        expect($this->cart->total())->toEqual(13798, 'Cart should have total of 137.98');
    });

    test('can add to the subtotal by percentage', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        $condition = Condition::percentage('Tax 10%', 10)->type('tax');

        $this->cart->condition($condition);

        expect($this->cart->subtotal())->toEqual(14299, 'Cart should have sub total of 142.99');
        expect($this->cart->total())->toEqual(14299, 'Cart should have total of 142.99');
    });

    test('can add to subtotal with multiple positive dollar conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Jacket',
            'price' => 8999,
            'quantity' => 1,
        ]);

        $shippingProtection = Condition::fixed('Shipping Protection', 500)->type('fee');

        $handling = Condition::fixed('Handling', 1000)->type('fee');

        $this->cart->condition($shippingProtection);
        $this->cart->condition($handling);

        expect($this->cart->subtotal())->toEqual(10499, 'Cart should have sub total of 104.99');
        expect($this->cart->total())->toEqual(10499, 'Cart should have a total of 104.99');
    });

    test('can add to subtotal with multiple positive percentage conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Jacket',
            'price' => 8999,
            'quantity' => 1,
        ]);

        $handlingFee = Condition::percentage('Handling Fee', 5)->type('fee');

        $packageProtection = Condition::percentage('Package Protection', 10)->type('fee');

        $this->cart->condition($handlingFee);
        $this->cart->condition($packageProtection);

        expect($this->cart->subtotal())->toEqual(10394, 'Cart should have sub total of 103.94');
        expect($this->cart->total())->toEqual(10394, 'Cart should have a total of 103.94');
    });

    test('can add to subtotal with mixed dollar and percentage conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Sample Item',
            'price' => 10000,
            'quantity' => 1,
        ]);

        $condition1 = Condition::fixed('Shipping Fee', 500)->type('fee');

        $condition2 = Condition::percentage('Package Protection', 10)->type('fee');

        $this->cart->condition($condition1);
        $this->cart->condition($condition2);

        expect($this->cart->subtotal())->toEqual(11550, 'Cart should have sub total of 115.50');
        expect($this->cart->total())->toEqual(11550, 'Cart should have a total of 115.50');
    });

    test('can discount the total by dollar amount', function () {
        $items = [
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 856,
                'name' => 'Sample Item 3',
                'price' => 5025,
                'quantity' => 1,
                'attributes' => [],
            ],
        ];

        $this->cart->add($items);

        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(18749, 'Cart should have total of 187.49');

        $condition = Condition::fixed('$15 Off', -1500)->type('discount')->onTotal();

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(17249, 'Cart should have total of 172.49');
    });

    test('can discount the total by percentage', function () {
        $items = [
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 856,
                'name' => 'Sample Item 3',
                'price' => 5025,
                'quantity' => 1,
                'attributes' => [],
            ],
        ];

        $this->cart->add($items);

        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(18749, 'Cart should have total of 187.49');

        $condition = Condition::percentage('Discount 10%', -10)->type('tax')->onTotal();

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(16874, 'Cart should have total of 168.74');
    });

    test('can discount total with multiple negative dollar conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax')->onTotal();

        $freeShipping = Condition::fixed('Free Shipping', -1000)->type('shipping')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(11352, 'Cart should have a total of 113.52');
    });

    test('can discount total with multiple negative percent conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax')->onTotal();

        $siteWideDiscount = Condition::percentage('Site Wide Discount', -1.99)->type('discount')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($siteWideDiscount);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(12106, 'Cart should have a total of 121.06');
    });

    test('can discount total with multiple mixed conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::percentage('Tax Free', -10)->type('tax')->onTotal();

        $freeShipping = Condition::fixed('Free Shipping', -1000)->type('shipping')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(11352, 'Cart should have a total of 113.52');
    });

    test('can add to the total by dollar amount', function () {
        $items = [
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 856,
                'name' => 'Sample Item 3',
                'price' => 5025,
                'quantity' => 1,
                'attributes' => [],
            ],
        ];

        $this->cart->add($items);

        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(18749, 'Cart should have total of 187.49');

        // add condition
        $condition = Condition::fixed('Shipping', 1299)->type('tax')->onTotal();

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(20048, 'Cart should have total of 200.48');
    });

    test('can add to the total by percentage', function () {
        $items = [
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 856,
                'name' => 'Sample Item 3',
                'price' => 5025,
                'quantity' => 1,
                'attributes' => [],
            ],
        ];

        $this->cart->add($items);

        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(18749, 'Cart should have total of 187.49');

        // add condition
        $condition = Condition::percentage('Tax 12.5%', 12.5)->type('tax')->onTotal();

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->subtotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->total())->toEqual(21093, 'Cart should have total of 210.93');
    });

    test('can add to the total with multiple positive dollar conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::fixed('Tax', 1000)->type('tax')->onTotal();

        $freeShipping = Condition::fixed('Shipping', 1500)->type('shipping')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(16224, 'Cart should have a total of 162.24');
    });

    test('can add to the total with multiple positive percent conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::percentage('Tax', 10)->type('tax')->onTotal();

        $siteWideDiscount = Condition::percentage('Site Wide Surcharge', 1.99)->type('discount')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($siteWideDiscount);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(15396, 'Cart should have a total of 153.96');
    });

    test('can add to the total with multiple mixed conditions', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = Condition::percentage('Tax', 10)->type('tax')->onTotal();

        $freeShipping = Condition::fixed('Shipping', 1500)->type('shipping')->onTotal();

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(16596, 'Cart should have a total of 165.96');
    });

    test('calculates a condition value after an earlier condition that adds to the subtotal', function () {
        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition(Condition::percentage('Tax', 10)->type('tax')->order(1));

        $this->cart->condition(Condition::percentage('Promo', -10)->type('discount')->order(2));

        expect($this->cart->subtotal())->toEqual(9900);
        expect($this->cart->conditionValue('Tax'))->toEqual(1000);
        expect($this->cart->conditionValue('Promo'))->toEqual(1100);
    });

    test('can update calculated condition values', function () {
        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 20000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $couponDiscount = Condition::fixed('Coupon Discount', -20000)->type('discount')->order(1);

        $giftCard = Condition::fixed('Gift Card', -20000)->type('discount')->order(2);

        $this->cart->condition($couponDiscount);
        $this->cart->condition($giftCard);

        expect($this->cart->conditionValue('Coupon Discount'))->toEqual(20000, 'Coupon Discount should be 200.0');
        expect($this->cart->conditionValue('Gift Card'))->toEqual(0, 'Gift Card should be 0');
        expect($this->cart->findCondition('Coupon Discount')->amountFor(20000))->toEqual(20000, 'Coupon Discount value should be 200.0');
        expect($this->cart->findCondition('Gift Card')->amountFor(0))->toEqual(0, 'Gift Card value should be 0');
    });

    test('calculate the subtotal correctly when one condition makes it $0, and the other adds $10', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $couponCode = Condition::percentage('Coupon code', -100)->type('discount')->order('1');

        $shipping = Condition::fixed('Shipping', 1000)->type('shipping')->order('2');

        $this->cart->condition($couponCode);
        $this->cart->condition($shipping);

        expect($this->cart->subtotal())->toEqual(1000, 'Cart should have sub total of 10.00');
        expect($this->cart->total())->toEqual(1000, 'Cart should have a total of 10.00');
    });

    test('calculate the subtotal correctly when one condition makes it $0 (with dollars), and the other adds $10', function () {
        $this->cart->add([
            [
                'id' => 456,
                'name' => 'Sample Item 1',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
            [
                'id' => 568,
                'name' => 'Sample Item 2',
                'price' => 6925,
                'quantity' => 1,
                'attributes' => [],
            ],
        ]);

        expect($this->cart->subtotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->total())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $couponCode = Condition::fixed('Coupon code', -13724)->type('discount')->order('1');

        $shipping = Condition::fixed('Shipping', 1000)->type('shipping')->order('2');

        $this->cart->condition($couponCode);
        $this->cart->condition($shipping);

        expect($this->cart->subtotal())->toEqual(1000, 'Cart should have sub total of 10.00');
        expect($this->cart->total())->toEqual(1000, 'Cart should have a total of 10.00');
    });

    test('can activate a dollar discount when a minimum amount is met', function () {
        $condition = Condition::fixed('Get $10 off when you spend $100', -1000)
            ->type('target')
            ->onTotal()
            ->minimum(10000);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->total())->toEqual(9000, 'Cart should have total of 90');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->total())->toEqual(17000, 'Cart should have total of 170');
    });

    test('can activate a percentage discount when a minimum amount is met', function () {
        $condition = Condition::percentage('Get 10% off when you spend $100', -10)
            ->type('target')
            ->onTotal()
            ->minimum(10000);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->total())->toEqual(9000, 'Cart should have total of 90');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->total())->toEqual(16200, 'Cart should have total of 162');
    });

    test('can remove a dollar value condition when a maximum is met', function () {
        $condition = Condition::fixed('Shipping', 1800)->type('target')->onTotal()->maximum(16000);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->total())->toEqual(10800, 'Cart should have total of 108');

        $this->cart->clear();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->total())->toEqual(18000, 'Cart should have total of 180');
    });

    test('can remove a percentage condition when a maximum is met', function () {
        $condition = Condition::percentage('Low Cart Tax', 10)->type('target')->onTotal()->maximum(14000);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->total())->toEqual(9900, 'Cart should have total of 99');

        $this->cart->clear();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->total())->toEqual(18000, 'Cart should have total of 180');
    });

    test('return cart conditions only when they are active', function () {
        $condition = Condition::fixed('Get $10 off when you spend $100', -1000)
            ->type('target')
            ->onTotal()
            ->minimum(10000);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->activeConditions())->toHaveCount(0, 'Cart should have 0 conditions');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->activeConditions())->toHaveCount(1, 'Cart should have 1 condition');
    });

    test('can be removed by condition name', function () {
        $shipping = Condition::fixed('Shipping', 1200)->type('shipping')->onTotal();

        $tax = Condition::fixed('Tax', 250)->type('tax')->onTotal();

        $item = [
            'id' => 456,
            'name' => 'Sample Item 1',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
        ];

        $this->cart->add($item);

        $this->cart->condition([$shipping, $tax]);

        // let's prove first we have now two conditions in the cart
        expect($this->cart->conditions()->count())->toEqual(2, 'Cart should have two conditions');

        // now let's remove a specific condition by condition name
        $this->cart->removeCondition('Tax');

        // cart should have now only 1 condition
        expect($this->cart->conditions()->count())->toEqual(1, 'Cart should have one condition');
        expect($this->cart->conditions()->first()->name)->toEqual('Shipping');
    });
});

describe('item level conditions', function () {
    test('can be added to an item', function () {
        $saleCondition = Condition::percentage('5% Discount', -5)->type('sale');

        $item = [
            'id' => 1,
            'name' => 'Chicken Curry',
            'price' => 1895,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => $saleCondition,
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->subtotal())->toEqual(1895);
        expect($this->cart->get(1)->total())->toEqual(1800);
        expect($this->cart->subtotal())->toEqual(1800, 'Cart should have subtotal of 18');
        expect($this->cart->total())->toEqual(1800, 'Cart should have total of 18');
    });

    test('can be removed by name', function () {
        $itemCondition1 = Condition::percentage('5% Site Wide Sale', -5)->type('sale');

        $itemCondition2 = Condition::fixed('Mother\'s Day Gift Pack', -2500)->type('promo');

        $item = [
            'id' => 1,
            'name' => 'Body Scrub Kit',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$itemCondition1, $itemCondition2],
        ];

        $this->cart->add($item);

        // let's very first the item has 2 conditions in it
        expect($this->cart->get(1)->conditions)->toHaveCount(2, 'The item should have two conditions');

        // now let's remove a condition on that item using the condition name
        $this->cart->removeItemCondition(1, '5% Site Wide Sale');

        // now we should have only 1 condition left on that item
        expect($this->cart->get(1)->conditions)->toHaveCount(1, 'Item should have one condition left');
        expect($this->cart->get(1)->conditions[0]->name)->toEqual('Mother\'s Day Gift Pack');
    });

    test('can add item with multiple negative item conditions', function () {
        $saleCondition = Condition::percentage('5% Sale', -5)->type('sale');

        $tenOff = Condition::fixed('$10 Off', -1000)->type('promo');

        $randomCondition = Condition::fixed('Winner', -1000)->type('winner');

        $item = [
            'id' => 1,
            'name' => 'Apple Headphones',
            'price' => 36980,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$saleCondition, $tenOff, $randomCondition],
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->subtotal())->toEqual(36980, 'Item subtotal with 1 item should be 369.80');
        expect($this->cart->get(1)->total())->toEqual(33131, 'Item subtotal with 1 item should be 331.31');
        expect($this->cart->subtotal())->toEqual(33131, 'Cart subtotal with 1 item should be 331.31');
        expect($this->cart->total())->toEqual(33131, 'Cart total with 1 item should be 331.31');
    });

    test('can add item with multiple positive item conditions', function () {
        $saleCondition = Condition::percentage('5% Surcharge', 5)->type('surcharge');

        $tenOff = Condition::fixed('Handling', 899)->type('handling');

        $randomCondition = Condition::fixed('Item Protection', 1449)->type('winner');

        $item = [
            'id' => 1,
            'name' => 'Apple Headphones',
            'price' => 36980,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$saleCondition, $tenOff, $randomCondition],
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->subtotal())->toEqual(36980, 'Item subtotal with 1 item should be 369.80');
        expect($this->cart->get(1)->total())->toEqual(41177, 'Item subtotal with 1 item should be 411.77');
        expect($this->cart->subtotal())->toEqual(41177, 'Cart subtotal with 1 item should be 411.77');
        expect($this->cart->total())->toEqual(41177, 'Cart total with 1 item should be 411.77');
    });

    test('can add item condition to an item that already has conditions', function () {
        $items = [
            [
                'id' => 1,
                'name' => 'Children\'s Bookcase',
                'price' => 6799,
                'quantity' => 1,
                'attributes' => [],
            ],
        ];

        $this->cart->add($items);

        $discount = Condition::fixed('$25 Off', -2500)->type('promo');

        $childrenDiscount = Condition::percentage('5% Off Childrens Items', -5)->type('coupon');

        $item = [
            'id' => 2,
            'name' => 'Children\'s Pack of Books',
            'price' => 3122,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$discount],
        ];

        $this->cart->add($item);

        // let's prove first we have 1 condition on this item
        expect($this->cart->get(2)->conditions)->toHaveCount(1, 'Item should have 1 condition');

        // now let's insert a condition on an existing item on the cart
        $this->cart->addItemCondition(2, $childrenDiscount);

        expect($this->cart->get(2)->conditions)->toHaveCount(2, 'Item should have 2 conditions');
    });

    test('will not take the price below 0', function () {
        $item = [
            'id' => 1,
            'name' => 'Picture Frame',
            'price' => 2250,
            'quantity' => 1,
            'attributes' => [],
        ];

        $condition = Condition::fixed('$25 Discount', -2500)->type('promo');

        $this->cart->add($item);
        $this->cart->addItemCondition(1, $condition);

        // Since the product price is 20 and the condition reduces it by 25,
        // check that the item's price has been prevented from dropping below zero.
        expect($this->cart->get(1)->total())->toEqual(0, "The item's price should be prevented from going below zero.");
    });

    test('can be removed by condition name', function () {
        $heavyItemSurcharge = Condition::fixed('Heavy Item Surcharge', 1000)->type('surcharge');

        $tax = Condition::percentage('Tax', 10)->type('tax');

        $item = [
            'id' => 12,
            'name' => 'Beer (1 box)',
            'price' => 41060,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$heavyItemSurcharge, $tax],
        ];

        $this->cart->add($item);

        expect($this->cart->get(12)->conditions)->toHaveCount(2, 'Item should have two conditions');

        $this->cart->removeItemCondition(12, 'Tax');

        expect($this->cart->get(12)->conditions)->toHaveCount(1, 'Item should have one condition');
    });
});
