<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The only way an order's status changes. Validates the transition table
 * (OrderStatus) and the order-dependent conditions, then appends to the
 * status history and the audit log. Transition and actor matrix:
 * docs/architecture/ORDER_MANAGEMENT.md §4 (which actor may call it is
 * decided by App\Domain\Orders\OrderWorkflow).
 */
final class ChangeOrderStatus
{
    /** @param array<string, mixed> $metadata */
    public function handle(Order $order, OrderStatus $to, ?User $by = null, ?string $note = null, array $metadata = []): Order
    {
        $note = $note === null ? null : trim($note);

        if (in_array($to, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true) && ($note === null || mb_strlen($note) < 3)) {
            throw new DomainRuleViolation('A reason is required to cancel or reject an order.');
        }

        return DB::transaction(function () use ($order, $to, $by, $note, $metadata) {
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

            OrderStatusHistory::record($locked, $from, $to, $by, $note, $metadata);
            app(AuditLogger::class)->record($by, AuditAction::ORDER_STATUS_CHANGED, $locked,
                ['from' => $from->value, 'to' => $to->value, 'reason' => $note, ...$metadata], factoryId: $locked->factory_id);

            return $order->refresh();
        });
    }

    private function assertConditions(Order $order, OrderStatus $to): void
    {
        $violation = self::conditionViolation($order, $to);

        if ($violation !== null) {
            throw new DomainRuleViolation($violation);
        }
    }

    /** Why the (state-machine-valid) move to $to is not possible now, or null. */
    public static function conditionViolation(Order $order, OrderStatus $to): ?string
    {
        return match (true) {
            $to === OrderStatus::PICKUP && ! $order->pickup_required => 'This order has no pickup.',
            $order->status === OrderStatus::ACCEPTED && $to === OrderStatus::RECEIVED && $order->pickup_required => 'This order must be picked up first.',
            $to === OrderStatus::WASHING && ! $order->isFinallyPriced() => 'The order must be finally priced before washing.',
            $to === OrderStatus::WASHING && ! $order->isFinalConfirmed() => 'The customer must confirm the final price before washing.',
            $to === OrderStatus::DELIVERING && ! $order->delivery_required => 'This order has no delivery.',
            $order->status === OrderStatus::READY && $to === OrderStatus::COMPLETED && $order->delivery_required => 'This order must be delivered first.',
            default => null,
        };
    }
}
