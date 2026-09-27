<?php

declare(strict_types=1);

namespace App\Enums;

/** percent values are basis points: 1000 = 10.00 %. */
enum DiscountType: string
{
    case FIXED = 'fixed';
    case PERCENT = 'percent';
}
