<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way an order's status changes. Validates the transition table
 * (OrderStatus) and the order-dependent conditions, then appends to the
 * status history. Transition table: docs/business/BUSINESS_RULES.md §10.
 */
final class ChangeOrderStatus
{
    public function handle(Order $order, OrderStatus $to, ?User $by = null, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $by, $note) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $from = $locked->status;

            if (! $from->canTransitionTo($to)) {
                throw new DomainRuleViolation("An order cannot move from {$from->value} to {$to->value}.");
            }

            $this->assertConditions($locked, $to);

            $locked->status = $to;

            if ($to === OrderStatus::COMPLETED) {
                $locked->completed_at = now();
            }

            if ($to === OrderStatus::CANCELLED || $to === OrderStatus::REJECTED) {
                $locked->cancelled_at = now();
                $locked->cancellation_reason = $note;
            }

            $locked->save();

            $history = new OrderStatusHistory;
            $history->forceFill([
                'order_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'changed_by' => $by?->id,
                'note' => $note,
            ])->save();

            return $order->refresh();
        });
    }

    private function assertConditions(Order $order, OrderStatus $to): void
    {
        $violation = match (true) {
            $to === OrderStatus::PICKUP && ! $order->pickup_required => 'This order has no pickup.',
            $order->status === OrderStatus::ACCEPTED && $to === OrderStatus::RECEIVED && $order->pickup_required => 'This order must be picked up first.',
            $to === OrderStatus::WASHING && ! $order->isFinallyPriced() => 'The order must be finally priced before washing.',
            $to === OrderStatus::DELIVERING && ! $order->delivery_required => 'This order has no delivery.',
            $order->status === OrderStatus::READY && $to === OrderStatus::COMPLETED && $order->delivery_required => 'This order must be delivered first.',
            default => null,
        };

        if ($violation !== null) {
            throw new DomainRuleViolation($violation);
        }
    }
}
