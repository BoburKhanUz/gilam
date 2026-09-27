<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\Measurement;
use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Corrects an item's estimated measurement while the order is PENDING or
 * ACCEPTED (after that only the factory's measurement changes). The price
 * snapshot is kept; the estimate is recalculated through the engine.
 */
final class UpdateItemEstimate
{
    public function handle(OrderItem $item, ?string $length, ?string $width, ?string $quantity, ?User $by = null): OrderItem
    {
        $order = $item->order;

        if (! in_array($order->status, [OrderStatus::PENDING, OrderStatus::ACCEPTED], true)) {
            throw new DomainRuleViolation('Estimates can only be changed while the order is pending or accepted.');
        }

        [$length, $width, $quantity] = Measurement::normalize($item->pricing_unit, $length, $width, $quantity);

        return DB::transaction(function () use ($item, $order, $length, $width, $quantity, $by) {
            $from = ['length' => $item->estimated_length, 'width' => $item->estimated_width, 'quantity' => $item->estimated_quantity, 'amount' => $item->estimated_amount];

            $item->forceFill([
                'estimated_length' => $length,
                'estimated_width' => $width,
                'estimated_quantity' => $quantity,
                'estimated_amount' => OrderCalculator::lineAmount($quantity, $item->unit_price),
            ])->save();

            (new RecalculateOrderTotals)->estimated($order);

            app(AuditLogger::class)->record($by, AuditAction::ORDER_ITEM_UPDATED, $order, [
                'order_item_id' => $item->id, 'from' => $from,
                'to' => ['length' => $length, 'width' => $width, 'quantity' => $quantity, 'amount' => $item->estimated_amount],
            ], factoryId: $order->factory_id);

            return $item;
        });
    }
}
