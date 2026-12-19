<?php

declare(strict_types=1);

namespace Wearepixel\Cart\Contracts;

use Wearepixel\Cart\Condition;

interface Conditionable
{
    public function toCondition(): Condition;
}
