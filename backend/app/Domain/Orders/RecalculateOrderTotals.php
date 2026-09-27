<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Models\Order;
use App\Models\OrderItem;

/** Rewrites an order's estimated or final totals from its stored item amounts. */
final class RecalculateOrderTotals
{
    public function estimated(Order $order): OrderTotals
    {
        $totals = OrderCalculator::totals(
            $order->items()->get()->map(fn (OrderItem $item) => ['kind' => $item->kind, 'amount' => $item->estimated_amount]),
            $order->discount_type,
            $order->discount_value,
        );

        $order->forceFill($totals->toColumns('estimated'))->save();
        $order->refresh();

        return $totals;
    }

    public function final(Order $order): OrderTotals
    {
        return OrderCalculator::totals(
            $order->items()->get()->map(fn (OrderItem $item) => ['kind' => $item->kind, 'amount' => (int) $item->final_amount]),
            $order->discount_type,
            $order->discount_value,
        );
    }
}
