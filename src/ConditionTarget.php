<?php

declare(strict_types=1);

namespace Wearepixel\Cart;

enum ConditionTarget: string
{
    case Subtotal = 'subtotal';
    case Total = 'total';
}
