<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\PricingUnit;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Adds a line to an order with an estimated measurement, snapshotting the
 * service and its CURRENT price (docs/database/DATABASE_DESIGN.md §6), then
 * recalculates the estimated totals.
 *
 * sqm:   length + width (area computed exactly), or an estimated area as quantity
 * piece: whole quantity (default 1)
 * fixed: quantity is always 1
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
    ): OrderItem {
        if ($order->isFinallyPriced()) {
            throw new DomainRuleViolation('Items cannot be added after the order has been finally priced.');
        }

        if ($order->status->isTerminal()) {
            throw new DomainRuleViolation('Items cannot be added to a closed order.');
        }

        if (! $service->is_active || $service->trashed()) {
            throw new DomainRuleViolation('This service is not available.');
        }

        if ($parent !== null && $parent->order_id !== $order->id) {
            throw new DomainRuleViolation('The parent item belongs to another order.');
        }

        $price = $service->currentPrice ?? throw new DomainRuleViolation('This service has no price.');
        [$length, $width, $quantity] = self::normalizeMeasurement($service->pricing_unit, $length, $width, $quantity);

        return DB::transaction(function () use ($order, $service, $price, $length, $width, $quantity, $parent, $notes) {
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

            return $item;
        });
    }

    /** @return array{0: ?string, 1: ?string, 2: string} [length, width, quantity] */
    public static function normalizeMeasurement(PricingUnit $unit, ?string $length, ?string $width, ?string $quantity): array
    {
        return match ($unit) {
            PricingUnit::SQM => match (true) {
                $length !== null && $width !== null => [$length, $width, OrderCalculator::area($length, $width)],
                $length === null && $width === null && $quantity !== null => [null, null, self::positive($quantity)],
                default => throw new DomainRuleViolation('Give both length and width, or an area.'),
            },
            PricingUnit::PIECE => [null, null, self::wholePieces($quantity ?? '1')],
            PricingUnit::FIXED => [null, null, '1'],
        };
    }

    private static function positive(string $quantity): string
    {
        if (Decimal::toScaledInt($quantity, OrderCalculator::QUANTITY_SCALE) <= 0) {
            throw new DomainRuleViolation('Quantity must be greater than zero.');
        }

        return $quantity;
    }

    private static function wholePieces(string $quantity): string
    {
        if (preg_match('/^[1-9]\d{0,5}$/', $quantity) !== 1) {
            throw new DomainRuleViolation('Pieces must be a whole number of at least 1.');
        }

        return $quantity;
    }
}
