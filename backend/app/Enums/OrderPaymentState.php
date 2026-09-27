<?php

declare(strict_types=1);

namespace App\Enums;

/** Derived from an order's payable / paid amounts — never stored (PRICING_ENGINE.md §8). */
enum OrderPaymentState: string
{
    case UNPAID = 'unpaid';
    case PARTIALLY_PAID = 'partially_paid';
    case PAID = 'paid';
    /** Paid more than the (final) amount: the difference is credit owed to the customer. */
    case OVERPAID = 'overpaid';

    public static function of(int $payable, int $paid): self
    {
        return match (true) {
            $paid > $payable => self::OVERPAID,
            $paid === $payable => self::PAID,
            $paid === 0 => self::UNPAID,
            default => self::PARTIALLY_PAID,
        };
    }
}
