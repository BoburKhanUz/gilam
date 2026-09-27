<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\OrderCalculation;
use App\Enums\OrderStatus;
use App\Enums\PricingUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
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

            // Same engine and snapshots as the estimate, with the recorded measurements.
            $totals = app(OrderCalculation::class)->preview($order->refresh(), [])->totals;

            $order->forceFill($totals->toColumns('final') + [
                'final_priced_at' => now(),
                'final_priced_by' => $by->id,
            ])->save();
            $order->refresh();

            // Not a status change, but the moment the customer must act (Phase 8 feed, CUSTOMER_MOBILE_APP.md §15).
            OrderStatusHistory::record($order, $order->status, $order->status, $by, null, [
                'event' => 'final_priced', 'estimated_total' => $order->estimated_total, 'final_total' => $order->final_total,
            ]);

            app(AuditLogger::class)->record($by, AuditAction::ORDER_FINAL_PRICED, $order, [
                'estimated_total' => $order->estimated_total,
                'final_total' => $order->final_total,
                'difference' => $order->final_total - $order->estimated_total,
            ], factoryId: $order->factory_id);

            return $totals;
        });
    }
}
