<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Pricing\OrderCalculation;
use App\Models\Order;

/** Rewrites an order's estimated totals through the pricing engine, from its own snapshots. */
final class RecalculateOrderTotals
{
    public function estimated(Order $order): OrderTotals
    {
        $totals = app(OrderCalculation::class)->estimate($order)->totals;
        $order->forceFill($totals->toColumns('estimated'))->save();
        $order->refresh();

        return $totals;
    }
}
