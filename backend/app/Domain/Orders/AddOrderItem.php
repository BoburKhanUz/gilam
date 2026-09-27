<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\Measurement;
use App\Enums\ServiceKind;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds a line to an order with an estimated measurement, snapshotting the
 * service and its CURRENT price (docs/database/DATABASE_DESIGN.md §6), then
 * recalculates the estimated totals.
 *
 * Measurement rules: App\Domain\Pricing\Measurement.
 */
final class AddOrderItem
{
    public function handle(
        Order $order,
        Service $service,
        ?string $length = null,
        ?string $width = null,
        ?string $quantity = null,
        ?OrderItem $parent = null,
        ?string $notes = null,
        ?User $by = null,
    ): OrderItem {
        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('Items cannot be added after the order has been finally priced.');
        }

        if ($order->status->isTerminal()) {
            throw new DomainRuleViolation('Items cannot be added to a closed order.');
        }

        // Checked here, not only by the composite foreign key (which would be a 500).
        if ($service->factory_id !== $order->factory_id) {
            throw new DomainRuleViolation('This service is not offered by the order\'s factory.');
        }

        if (! $service->is_active || $service->trashed()) {
            throw new DomainRuleViolation('This service is not available.');
        }

        if ($service->kind === ServiceKind::DELIVERY && ! $order->pickup_required && ! $order->delivery_required) {
            throw new DomainRuleViolation('A pickup/delivery charge needs an order with pickup or delivery.');
        }

        if ($parent !== null && $parent->order_id !== $order->id) {
            throw new DomainRuleViolation('The parent item belongs to another order.');
        }

        $price = $service->currentPrice ?? throw new DomainRuleViolation('This service has no price.');
        [$length, $width, $quantity] = Measurement::normalize($service->pricing_unit, $length, $width, $quantity);

        return DB::transaction(function () use ($order, $service, $price, $length, $width, $quantity, $parent, $notes, $by) {
            $item = new OrderItem;
            $item->forceFill([
                'factory_id' => $order->factory_id,
                'order_id' => $order->id,
                'service_id' => $service->id,
                'service_price_id' => $price->id,
                'parent_item_id' => $parent?->id,
                'service_name' => $service->name,
                'kind' => $service->kind,
                'pricing_unit' => $service->pricing_unit,
                'unit_price' => $price->amount,
                'estimated_length' => $length,
                'estimated_width' => $width,
                'estimated_quantity' => $quantity,
                'estimated_amount' => OrderCalculator::lineAmount($quantity, $price->amount),
                'notes' => $notes,
                'sort_order' => (int) $order->items()->max('sort_order') + 1,
            ])->save();

            (new RecalculateOrderTotals)->estimated($order);

            app(AuditLogger::class)->record($by, AuditAction::ORDER_ITEM_ADDED, $order, [
                'order_item_id' => $item->id, 'service_id' => $service->id, 'service_name' => $service->name,
                'quantity' => $quantity, 'unit_price' => $price->amount, 'estimated_amount' => $item->estimated_amount,
            ], factoryId: $order->factory_id);

            return $item;
        });
    }
}
