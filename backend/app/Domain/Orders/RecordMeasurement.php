<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\Measurement;
use App\Enums\OrderStatus;
use App\Enums\PricingUnit;
use App\Models\OrderItem;
use App\Models\User;

/**
 * The factory's final measurement of an item. The customer's estimate on the
 * same row is never touched. Only while the order is being measured.
 */
final class RecordMeasurement
{
    public function handle(OrderItem $item, User $measuredBy, ?string $length = null, ?string $width = null, ?string $quantity = null): OrderItem
    {
        $order = $item->order;

        if ($order->status !== OrderStatus::MEASURING || $order->isFinallyPriced()) {
            throw new DomainRuleViolation('Items can only be measured while the order is in MEASURING and not yet priced.');
        }

        if ($item->pricing_unit === PricingUnit::SQM && ($length === null || $width === null)) {
            throw new DomainRuleViolation('A final m² measurement needs both length and width.');
        }

        [$length, $width, $quantity] = Measurement::normalize($item->pricing_unit, $length, $width, $quantity);

        $item->forceFill([
            'final_length' => $length,
            'final_width' => $width,
            'final_quantity' => $quantity,
            'final_amount' => OrderCalculator::lineAmount($quantity, $item->unit_price),
            'measured_by' => $measuredBy->id,
            'measured_at' => now(),
        ])->save();

        app(AuditLogger::class)->record($measuredBy, AuditAction::ORDER_MEASUREMENT_RECORDED, $order, [
            'order_item_id' => $item->id, 'length' => $length, 'width' => $width, 'quantity' => $quantity,
            'estimated_quantity' => $item->estimated_quantity, 'final_amount' => $item->final_amount,
        ], factoryId: $order->factory_id);

        return $item;
    }
}
