<?php

declare(strict_types=1);

namespace App\Enums;

/** Quantity is m² (length × width), a piece count, or 1 for a fixed price. */
enum PricingUnit: string
{
    case SQM = 'sqm';
    case PIECE = 'piece';
    case FIXED = 'fixed';
}
