<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\OrderStatus;
use App\Enums\PricingUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Computes and stores the final totals once every item is measured. Fixed-price
 * lines need no measurement (their final quantity is 1). The estimated totals
 * stay untouched beside them.
 */
final class FinalizeOrderPricing
{
    public function handle(Order $order, User $by): OrderTotals
    {
        if ($order->status !== OrderStatus::MEASURING) {
            throw new DomainRuleViolation('An order is finally priced while it is in MEASURING.');
        }

        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('The order is already finally priced.');
        }

        return DB::transaction(function () use ($order, $by) {
            $items = $order->items()->get();

            if ($items->isEmpty()) {
                throw new DomainRuleViolation('An order without items cannot be priced.');
            }

            $items->where('pricing_unit', PricingUnit::FIXED)
                ->reject(fn (OrderItem $item) => $item->isMeasured())
                ->each(fn (OrderItem $item) => (new RecordMeasurement)->handle($item, $by));

            if ($order->items()->whereNull('final_amount')->exists()) {
                throw new DomainRuleViolation('Every item must be measured before the order is priced.');
            }

            $totals = (new RecalculateOrderTotals)->final($order);

            $order->forceFill($totals->toColumns('final') + [
                'final_priced_at' => now(),
                'final_priced_by' => $by->id,
            ])->save();
            $order->refresh();

            return $totals;
        });
    }
}
