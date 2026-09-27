<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\DiscountType;
use App\Models\Order;

/**
 * Sets (or clears, with null) the order's discount before final pricing and
 * recalculates the estimate. Fixed: whole UZS; percent: basis points
 * (1000 = 10.00 %). Applied to subtotal + additional services, never delivery.
 */
final class SetOrderDiscount
{
    public function handle(Order $order, ?DiscountType $type, ?int $value = null): OrderTotals
    {
        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('The discount cannot change after the order has been finally priced.');
        }

        if ($type !== null && ($value === null || $value < 0 || ($type === DiscountType::PERCENT && $value > 10_000))) {
            throw new DomainRuleViolation('Invalid discount: fixed must be ≥ 0 UZS, percent 0–10000 basis points.');
        }

        $order->forceFill(['discount_type' => $type, 'discount_value' => $type === null ? null : $value])->save();

        return (new RecalculateOrderTotals)->estimated($order);
    }
}
