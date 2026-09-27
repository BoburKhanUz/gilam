<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\PricingEngine;
use App\Enums\DiscountType;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets (or clears, with null) the order's discount before final pricing and
 * recalculates the estimate. Fixed: whole UZS, never more than cleaning +
 * extras (refused, not capped — PRICING_ENGINE.md E3); percent: basis points
 * (1000 = 10.00 %). Never applied to delivery. Audited.
 */
final class SetOrderDiscount
{
    public function handle(Order $order, ?DiscountType $type, ?int $value = null, ?User $by = null): OrderTotals
    {
        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('The discount cannot change after the order has been finally priced.');
        }

        PricingEngine::assertDiscountFits($type, $type === null ? null : $value, $order->estimated_subtotal + $order->estimated_additional_total);

        return DB::transaction(function () use ($order, $type, $value, $by) {
            $from = ['type' => $order->discount_type?->value, 'value' => $order->discount_value];
            $order->forceFill(['discount_type' => $type, 'discount_value' => $type === null ? null : $value])->save();
            $totals = (new RecalculateOrderTotals)->estimated($order);

            app(AuditLogger::class)->record($by, AuditAction::ORDER_DISCOUNT_CHANGED, $order, [
                'from' => $from,
                'to' => ['type' => $type?->value, 'value' => $type === null ? null : $value],
                'estimated_discount' => $totals->discount,
            ], factoryId: $order->factory_id);

            return $totals;
        });
    }
}
