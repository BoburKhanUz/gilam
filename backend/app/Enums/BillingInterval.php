<?php

declare(strict_types=1);

namespace App\Enums;

enum BillingInterval: string
{
    case MONTH = 'month';
    case YEAR = 'year';
}
