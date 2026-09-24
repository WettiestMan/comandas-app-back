<?php

namespace App\Enums;

enum SplitStrategy: string
{
    case ByProducts = 'BY_PRODUCTS';
    case ByAmount = 'BY_AMOUNT';
    case EqualParts = 'EQUAL_PARTS';
}
