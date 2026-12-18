<?php

use Wearepixel\Cart\Cart;
use Wearepixel\Cart\CartCondition;
use Wearepixel\Cart\CartConditionCollection;
use Wearepixel\Cart\Drivers\SessionDriver;
use Wearepixel\Cart\Tests\Helpers\SessionMock;

beforeEach(function () {
    $events = Mockery::mock('Illuminate\Contracts\Events\Dispatcher');
    $events->shouldReceive('dispatch');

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
        $siteWideDiscount = new CartCondition([
            'name' => 'Site Wide Discount',
            'type' => 'discount',
            'target' => 'total',
            'value' => '-5%',
        ]);

        $giftCard = new CartCondition([
            'name' => 'Gift Card',
            'type' => 'gift_card',
            'target' => 'total',
            'value' => '-2500',
        ]);

        $itemCondition = new CartCondition([
            'name' => 'Item Discount',
            'type' => 'discount',
            'value' => '-5%',
        ]);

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

        expect($this->cart->getConditions()->count())->toEqual(2, 'Cart should have two conditions');
        expect($this->cart->get(1)['conditions'])->toHaveCount(1, 'Cart should have one condition');

        $this->cart->clearAllConditions();

        expect($this->cart->getConditions()->count())->toEqual(0, 'Cart should have no conditions now');
        expect($this->cart->get(1)['conditions'])->toHaveCount(0, 'Cart items should have no conditions now');
    });

    test('can be converted to array', function () {
        $condition = new CartCondition([
            'name' => 'Site Wide Discount',
            'type' => 'discount',
            'target' => 'total',
            'value' => '-5%',
        ]);

        $this->cart->condition($condition);

        $conditions = $this->cart->getConditions(true);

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
        $conditionOne = new CartCondition([
            'name' => '5% Site Wide Sale',
            'type' => 'sale',
            'value' => '-5%',
        ]);

        $conditionTwo = new CartCondition([
            'name' => 'Mother\'s Day Gift Pack',
            'type' => 'promo',
            'value' => '-2500',
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Body Scrub Kit',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition([$conditionOne, $conditionTwo]);

        // let's very first the item has 2 conditions in it
        expect($this->cart->getConditions())->toHaveCount(2, 'The item should have two conditions');

        // now let's remove a condition on that item using the condition name
        $this->cart->removeCartCondition('5% Site Wide Sale');

        // now we should have only 1 condition left on that item
        expect($this->cart->getConditions())->toHaveCount(1, 'Item should have one condition left');
        expect($this->cart->getConditions()->first()->getName())->toEqual('Mother\'s Day Gift Pack');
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

        $condition = new CartCondition([
            'name' => '$5 Discount',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-500',
        ]);

        $this->cart->condition($condition);

        $conditions = $this->cart->getConditions();

        expect($conditions)->toHaveCount(1, 'Cart should have one condition');
        expect($conditions)->toBeInstanceOf(CartConditionCollection::class);
    });

    test('can get conditions by name', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        $conditionOne = new CartCondition([
            'name' => '$5 Discount',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-500',
        ]);

        $conditionTwo = new CartCondition([
            'name' => '5% Off',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-5%',
        ]);

        $this->cart->condition($conditionOne);
        $this->cart->condition($conditionTwo);

        $conditions = $this->cart->getConditions();

        expect($conditions)->toHaveCount(2, 'Cart should have two conditions');
        expect($conditions)->toBeInstanceOf(CartConditionCollection::class);

        $condition = $this->cart->getCondition('5% Off');

        expect($condition)->toBeInstanceOf(CartCondition::class);
        expect($condition->getName())->toEqual('5% Off');
        expect($condition->getValue())->toEqual('-5%');
    });

    test('can discount the subtotal by dollar amount', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = new CartCondition([
            'name' => '$5 Discount',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-500',
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getSubTotal())->toEqual(12499);
        expect($this->cart->getTotal())->toEqual(12499);
    });

    test('can discount the subtotal by percentage', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = new CartCondition([
            'name' => '5% Off',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-5%',
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getSubTotal())->toEqual(12349);
        expect($this->cart->getTotal())->toEqual(12349);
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Free Shipping',
            'type' => 'shipping',
            'target' => 'subtotal',
            'value' => '-1000',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(11352, 'Cart should have sub total of 113.52');
        expect($this->cart->getTotal())->toEqual(11352, 'Cart should have a total of 113.52');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Site Wide Discount',
            'type' => 'shipping',
            'target' => 'subtotal',
            'value' => '-1.99%',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(12106, 'Cart should have sub total of 121.06');
        expect($this->cart->getTotal())->toEqual(12106, 'Cart should have a total of 121.06');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');

        // add condition
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '-10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Free Shipping',
            'type' => 'shipping',
            'target' => 'subtotal',
            'value' => '-1000',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(11352, 'Cart should have sub total of 113.52');
        expect($this->cart->getTotal())->toEqual(11352, 'Cart should have a total of 113.52');
    });

    test('can add to the subtotal by dollar amount', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes with Bundled Item',
            'price' => 12999,
            'quantity' => 1,
        ]);

        // add condition to subtotal
        $condition = new CartCondition([
            'name' => 'Bundled Item',
            'type' => 'bundled_item',
            'target' => 'subtotal',
            'value' => '799',
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getSubTotal())->toEqual(13798, 'Cart should have sub total of 137.98');
        expect($this->cart->getTotal())->toEqual(13798, 'Cart should have total of 137.98');
    });

    test('can add to the subtotal by percentage', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Shoes',
            'price' => 12999,
            'quantity' => 1,
        ]);

        $condition = new CartCondition([
            'name' => 'Tax 10%',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '10%',
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getSubTotal())->toEqual(14299, 'Cart should have sub total of 142.99');
        expect($this->cart->getTotal())->toEqual(14299, 'Cart should have total of 142.99');
    });

    test('can add to subtotal with multiple positive dollar conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Jacket',
            'price' => 8999,
            'quantity' => 1,
        ]);

        $shippingProtection = new CartCondition([
            'name' => 'Shipping Protection',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '500',
        ]);

        $handling = new CartCondition([
            'name' => 'Handling',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '1000',
        ]);

        $this->cart->condition($shippingProtection);
        $this->cart->condition($handling);

        expect($this->cart->getSubTotal())->toEqual(10499, 'Cart should have sub total of 104.99');
        expect($this->cart->getTotal())->toEqual(10499, 'Cart should have a total of 104.99');
    });

    test('can add to subtotal with multiple positive percentage conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Leather Jacket',
            'price' => 8999,
            'quantity' => 1,
        ]);

        $handlingFee = new CartCondition([
            'name' => 'Handling Fee',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '5%',
        ]);

        $packageProtection = new CartCondition([
            'name' => 'Package Protection',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '10%',
        ]);

        $this->cart->condition($handlingFee);
        $this->cart->condition($packageProtection);

        expect($this->cart->getSubTotal())->toEqual(10394, 'Cart should have sub total of 103.94');
        expect($this->cart->getTotal())->toEqual(10394, 'Cart should have a total of 103.94');
    });

    test('can add to subtotal with mixed dollar and percentage conditions', function () {
        $this->cart->add([
            'id' => 456,
            'name' => 'Sample Item',
            'price' => 10000,
            'quantity' => 1,
        ]);

        $condition1 = new CartCondition([
            'name' => 'Shipping Fee',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '500',
        ]);

        $condition2 = new CartCondition([
            'name' => 'Package Protection',
            'type' => 'fee',
            'target' => 'subtotal',
            'value' => '10%',
        ]);

        $this->cart->condition($condition1);
        $this->cart->condition($condition2);

        expect($this->cart->getSubTotal())->toEqual(11550, 'Cart should have sub total of 115.50');
        expect($this->cart->getTotal())->toEqual(11550, 'Cart should have a total of 115.50');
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

        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(18749, 'Cart should have total of 187.49');

        $condition = new CartCondition([
            'name' => '$15 Off',
            'type' => 'discount',
            'target' => 'total',
            'value' => '-1500',
        ]);

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(17249, 'Cart should have total of 172.49');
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

        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(18749, 'Cart should have total of 187.49');

        $condition = new CartCondition([
            'name' => 'Discount 10%',
            'type' => 'tax',
            'target' => 'total',
            'value' => '-10%',
        ]);

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(16874, 'Cart should have total of 168.74');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'total',
            'value' => '-10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Free Shipping',
            'type' => 'shipping',
            'target' => 'total',
            'value' => '-1000',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(11352, 'Cart should have a total of 113.52');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'total',
            'value' => '-10%',
        ]);

        $siteWideDiscount = new CartCondition([
            'name' => 'Site Wide Discount',
            'type' => 'discount',
            'target' => 'total',
            'value' => '-1.99%',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($siteWideDiscount);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(12106, 'Cart should have a total of 121.06');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax Free',
            'type' => 'tax',
            'target' => 'total',
            'value' => '-10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Free Shipping',
            'type' => 'shipping',
            'target' => 'total',
            'value' => '-1000',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(11352, 'Cart should have a total of 113.52');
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

        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(18749, 'Cart should have total of 187.49');

        // add condition
        $condition = new CartCondition([
            'name' => 'Shipping',
            'type' => 'tax',
            'target' => 'total',
            'value' => '1299',
        ]);

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(20048, 'Cart should have total of 200.48');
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

        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(18749, 'Cart should have total of 187.49');

        // add condition
        $condition = new CartCondition([
            'name' => 'Tax 12.5%',
            'type' => 'tax',
            'target' => 'total',
            'value' => '12.5%',
        ]);

        $this->cart->condition($condition);

        // no changes in subtotal as the condition's target added was for total
        expect($this->cart->getSubTotal())->toEqual(18749, 'Cart should have sub total of 187.49');
        expect($this->cart->getTotal())->toEqual(21093, 'Cart should have total of 210.93');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'total',
            'value' => '1000',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Shipping',
            'type' => 'shipping',
            'target' => 'total',
            'value' => '1500',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(16224, 'Cart should have a total of 162.24');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'total',
            'value' => '10%',
        ]);

        $siteWideDiscount = new CartCondition([
            'name' => 'Site Wide Surcharge',
            'type' => 'discount',
            'target' => 'total',
            'value' => '1.99%',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($siteWideDiscount);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(15396, 'Cart should have a total of 153.96');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $taxFree = new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'total',
            'value' => '10%',
        ]);

        $freeShipping = new CartCondition([
            'name' => 'Shipping',
            'type' => 'shipping',
            'target' => 'total',
            'value' => '1500',
        ]);

        $this->cart->condition($taxFree);
        $this->cart->condition($freeShipping);

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(16596, 'Cart should have a total of 165.96');
    });

    test('calculates a condition value after an earlier condition that adds to the subtotal', function () {
        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 10000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition(new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'subtotal',
            'value' => '10%',
            'order' => 1,
        ]));

        $this->cart->condition(new CartCondition([
            'name' => 'Promo',
            'type' => 'discount',
            'target' => 'subtotal',
            'value' => '-10%',
            'order' => 2,
        ]));

        expect($this->cart->getSubTotal())->toEqual(9900);
        expect($this->cart->getCalculatedValueForCondition('Tax'))->toEqual(1000);
        expect($this->cart->getCalculatedValueForCondition('Promo'))->toEqual(1100);
    });

    test('can update calculated condition values', function () {
        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 20000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $couponDiscount = new CartCondition([
            'name' => 'Coupon Discount',
            'type' => 'discount',
            'target' => 'subtotal',
            'value' => '-20000',
            'order' => 1,
        ]);

        $giftCard = new CartCondition([
            'name' => 'Gift Card',
            'type' => 'discount',
            'target' => 'subtotal',
            'value' => '-20000',
            'order' => 2,
        ]);

        $this->cart->condition($couponDiscount);
        $this->cart->condition($giftCard);

        expect($this->cart->getCalculatedValueForCondition('Coupon Discount'))->toEqual(20000, 'Coupon Discount should be 200.0');
        expect($this->cart->getCalculatedValueForCondition('Gift Card'))->toEqual(0, 'Gift Card should be 0');
        expect($this->cart->getCondition('Coupon Discount')->getCalculatedValue(20000))->toEqual(20000, 'Coupon Discount value should be 200.0');
        expect($this->cart->getCondition('Gift Card')->getCalculatedValue(0))->toEqual(0, 'Gift Card value should be 0');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $couponCode = new CartCondition([
            'name' => 'Coupon code',
            'type' => 'discount',
            'target' => 'subtotal',
            'order' => '1',
            'value' => '-100%',
        ]);

        $shipping = new CartCondition([
            'name' => 'Shipping',
            'type' => 'shipping',
            'target' => 'subtotal',
            'order' => '2',
            'value' => '1000',
        ]);

        $this->cart->condition($couponCode);
        $this->cart->condition($shipping);

        expect($this->cart->getSubTotal())->toEqual(1000, 'Cart should have sub total of 10.00');
        expect($this->cart->getTotal())->toEqual(1000, 'Cart should have a total of 10.00');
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

        expect($this->cart->getSubTotal())->toEqual(13724, 'Cart should have sub total of 137.24');
        expect($this->cart->getTotal())->toEqual(13724, 'Cart should have total of 137.24');

        // add conditions
        $couponCode = new CartCondition([
            'name' => 'Coupon code',
            'type' => 'discount',
            'target' => 'subtotal',
            'order' => '1',
            'value' => '-13724',
        ]);

        $shipping = new CartCondition([
            'name' => 'Shipping',
            'type' => 'shipping',
            'target' => 'subtotal',
            'order' => '2',
            'value' => '1000',
        ]);

        $this->cart->condition($couponCode);
        $this->cart->condition($shipping);

        expect($this->cart->getSubTotal())->toEqual(1000, 'Cart should have sub total of 10.00');
        expect($this->cart->getTotal())->toEqual(1000, 'Cart should have a total of 10.00');
    });

    test('can activate a dollar discount when a minimum amount is met', function () {
        $condition = new CartCondition([
            'name' => 'Get $10 off when you spend $100',
            'type' => 'target',
            'target' => 'total',
            'value' => '-1000',
            'minimum' => 10000,
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getTotal())->toEqual(9000, 'Cart should have total of 90');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->getTotal())->toEqual(17000, 'Cart should have total of 170');
    });

    test('can activate a percentage discount when a minimum amount is met', function () {
        $condition = new CartCondition([
            'name' => 'Get 10% off when you spend $100',
            'type' => 'target',
            'target' => 'total',
            'value' => '-10%',
            'minimum' => 10000,
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getTotal())->toEqual(9000, 'Cart should have total of 90');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->getTotal())->toEqual(16200, 'Cart should have total of 162');
    });

    test('can remove a dollar value condition when a maximum is met', function () {
        $condition = new CartCondition([
            'name' => 'Shipping',
            'type' => 'target',
            'target' => 'total',
            'value' => '1800',
            'maximum' => 16000,
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getTotal())->toEqual(10800, 'Cart should have total of 108');

        $this->cart->clear();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->getTotal())->toEqual(18000, 'Cart should have total of 180');
    });

    test('can remove a percentage condition when a maximum is met', function () {
        $condition = new CartCondition([
            'name' => 'Low Cart Tax',
            'type' => 'target',
            'target' => 'total',
            'value' => '10%',
            'maximum' => 14000,
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getTotal())->toEqual(9900, 'Cart should have total of 99');

        $this->cart->clear();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->getTotal())->toEqual(18000, 'Cart should have total of 180');
    });

    test('return cart conditions only when they are active', function () {
        $condition = new CartCondition([
            'name' => 'Get $10 off when you spend $100',
            'type' => 'target',
            'target' => 'total',
            'value' => '-1000',
            'minimum' => 10000,
        ]);

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 1,
            'attributes' => [],
        ]);

        $this->cart->condition($condition);

        expect($this->cart->getConditions(active: true))->toHaveCount(0, 'Cart should have 0 conditions');

        $this->cart->clearItems();

        $this->cart->add([
            'id' => 1,
            'name' => 'Apple iPhone 15',
            'price' => 9000,
            'quantity' => 2,
            'attributes' => [],
        ]);

        expect($this->cart->getConditions(active: true))->toHaveCount(1, 'Cart should have 1 condition');
    });

    test('can be removed by condition name', function () {
        $shipping = new CartCondition([
            'name' => 'Shipping',
            'type' => 'shipping',
            'target' => 'total',
            'value' => '1200',
        ]);

        $tax = new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'target' => 'total',
            'value' => '250',
        ]);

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
        expect($this->cart->getConditions()->count())->toEqual(2, 'Cart should have two conditions');

        // now let's remove a specific condition by condition name
        $this->cart->removeCartCondition('Tax');

        // cart should have now only 1 condition
        expect($this->cart->getConditions()->count())->toEqual(1, 'Cart should have one condition');
        expect($this->cart->getConditions()->first()->getName())->toEqual('Shipping');
    });
});

describe('item level conditions', function () {
    test('can be added to an item', function () {
        $saleCondition = new CartCondition([
            'name' => '5% Discount',
            'type' => 'sale',
            'value' => '-5%',
        ]);

        $item = [
            'id' => 1,
            'name' => 'Chicken Curry',
            'price' => 1895,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => $saleCondition,
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->getPriceSum())->toEqual(1895);
        expect($this->cart->get(1)->getPriceSumWithConditions())->toEqual(1800);
        expect($this->cart->getSubTotal())->toEqual(1800, 'Cart should have subtotal of 18');
        expect($this->cart->getTotal())->toEqual(1800, 'Cart should have total of 18');
    });

    test('can be removed by name', function () {
        $itemCondition1 = new CartCondition([
            'name' => '5% Site Wide Sale',
            'type' => 'sale',
            'value' => '-5%',
        ]);

        $itemCondition2 = new CartCondition([
            'name' => 'Mother\'s Day Gift Pack',
            'type' => 'promo',
            'value' => '-2500',
        ]);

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
        expect($this->cart->get(1)['conditions'])->toHaveCount(2, 'The item should have two conditions');

        // now let's remove a condition on that item using the condition name
        $this->cart->removeItemCondition(1, '5% Site Wide Sale');

        // now we should have only 1 condition left on that item
        expect($this->cart->get(1)['conditions'])->toHaveCount(1, 'Item should have one condition left');
        expect($this->cart->get(1)['conditions'][0]->getName())->toEqual('Mother\'s Day Gift Pack');
    });

    test('can add item with multiple negative item conditions', function () {
        $saleCondition = new CartCondition([
            'name' => '5% Sale',
            'type' => 'sale',
            'value' => '-5%',
        ]);

        $tenOff = new CartCondition([
            'name' => '$10 Off',
            'type' => 'promo',
            'value' => '-1000',
        ]);

        $randomCondition = new CartCondition([
            'name' => 'Winner',
            'type' => 'winner',
            'value' => '-1000',
        ]);

        $item = [
            'id' => 1,
            'name' => 'Apple Headphones',
            'price' => 36980,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$saleCondition, $tenOff, $randomCondition],
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->getPriceSum())->toEqual(36980, 'Item subtotal with 1 item should be 369.80');
        expect($this->cart->get(1)->getPriceSumWithConditions())->toEqual(33131, 'Item subtotal with 1 item should be 331.31');
        expect($this->cart->getSubTotal())->toEqual(33131, 'Cart subtotal with 1 item should be 331.31');
        expect($this->cart->getTotal())->toEqual(33131, 'Cart total with 1 item should be 331.31');
    });

    test('can add item with multiple positive item conditions', function () {
        $saleCondition = new CartCondition([
            'name' => '5% Surcharge',
            'type' => 'surcharge',
            'value' => '5%',
        ]);

        $tenOff = new CartCondition([
            'name' => 'Handling',
            'type' => 'handling',
            'value' => '899',
        ]);

        $randomCondition = new CartCondition([
            'name' => 'Item Protection',
            'type' => 'winner',
            'value' => '1449',
        ]);

        $item = [
            'id' => 1,
            'name' => 'Apple Headphones',
            'price' => 36980,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$saleCondition, $tenOff, $randomCondition],
        ];

        $this->cart->add($item);

        expect($this->cart->get(1)->getPriceSum())->toEqual(36980, 'Item subtotal with 1 item should be 369.80');
        expect($this->cart->get(1)->getPriceSumWithConditions())->toEqual(41177, 'Item subtotal with 1 item should be 411.77');
        expect($this->cart->getSubTotal())->toEqual(41177, 'Cart subtotal with 1 item should be 411.77');
        expect($this->cart->getTotal())->toEqual(41177, 'Cart total with 1 item should be 411.77');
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

        $discount = new CartCondition([
            'name' => '$25 Off',
            'type' => 'promo',
            'value' => '-2500',
        ]);

        $childrenDiscount = new CartCondition([
            'name' => '5% Off Childrens Items',
            'type' => 'coupon',
            'value' => '-5%',
        ]);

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
        expect($this->cart->get(2)['conditions'])->toHaveCount(1, 'Item should have 1 condition');

        // now let's insert a condition on an existing item on the cart
        $this->cart->addItemCondition(2, $childrenDiscount);

        expect($this->cart->get(2)['conditions'])->toHaveCount(2, 'Item should have 2 conditions');
    });

    test('will not take the price below 0', function () {
        $item = [
            'id' => 1,
            'name' => 'Picture Frame',
            'price' => 2250,
            'quantity' => 1,
            'attributes' => [],
        ];

        $condition = new CartCondition([
            'name' => '$25 Discount',
            'type' => 'promo',
            'value' => '-2500',
        ]);

        $this->cart->add($item);
        $this->cart->addItemCondition(1, $condition);

        // Since the product price is 20 and the condition reduces it by 25,
        // check that the item's price has been prevented from dropping below zero.
        expect($this->cart->get(1)->getPriceSumWithConditions())->toEqual(0, "The item's price should be prevented from going below zero.");
    });

    test('can be removed by condition name', function () {
        $heavyItemSurcharge = new CartCondition([
            'name' => 'Heavy Item Surcharge',
            'type' => 'surcharge',
            'value' => '1000',
        ]);

        $tax = new CartCondition([
            'name' => 'Tax',
            'type' => 'tax',
            'value' => '10%',
        ]);

        $item = [
            'id' => 12,
            'name' => 'Beer (1 box)',
            'price' => 41060,
            'quantity' => 1,
            'attributes' => [],
            'conditions' => [$heavyItemSurcharge, $tax],
        ];

        $this->cart->add($item);

        expect($this->cart->get(12)['conditions'])->toHaveCount(2, 'Item should have two conditions');

        $this->cart->removeItemCondition(12, 'Tax');

        expect($this->cart->get(12)['conditions'])->toHaveCount(1, 'Item should have one condition');
    });
});
