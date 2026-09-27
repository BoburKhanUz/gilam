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
 * Who may move an order where (docs/architecture/ORDER_MANAGEMENT.md §4).
 * The transition itself — table, conditions, history, audit — is always
 * ChangeOrderStatus; this class adds the actor rules on top.
 */
final class OrderWorkflow
{
    /** Statuses a staff member reaches through advance(); the others have dedicated actions. */
    public const PROGRESS = [OrderStatus::PICKUP, OrderStatus::RECEIVED, OrderStatus::MEASURING, OrderStatus::WASHING,
        OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING, OrderStatus::COMPLETED];

    public function __construct(private readonly ChangeOrderStatus $status) {}

    public function accept(Order $order, User $staff): Order
    {
        return $this->status->handle($order, OrderStatus::ACCEPTED, $staff);
    }

    public function reject(Order $order, User $staff, string $reason): Order
    {
        return $this->status->handle($order, OrderStatus::REJECTED, $staff, $reason);
    }

    public function cancelByStaff(Order $order, User $staff, string $reason): Order
    {
        return $this->status->handle($order, OrderStatus::CANCELLED, $staff, $reason);
    }

    /**
     * A customer cancels their own order before the factory has it (PENDING,
     * ACCEPTED), or declines the final price (MEASURING, priced, not confirmed).
     */
    public function cancelByCustomer(Order $order, User $customer, string $reason): Order
    {
        $this->assertOwner($order, $customer);

        if (! self::customerMayCancel($order)) {
            throw new DomainRuleViolation('This order can no longer be cancelled from the app; please contact the factory.');
        }

        return $this->status->handle($order, OrderStatus::CANCELLED, $customer, $reason,
            $order->status === OrderStatus::MEASURING ? ['event' => 'final_price_declined', 'final_total' => $order->final_total] : []);
    }

    /** Before the factory has the carpets, or declining an unconfirmed final price. */
    public static function customerMayCancel(Order $order): bool
    {
        return in_array($order->status, [OrderStatus::PENDING, OrderStatus::ACCEPTED], true)
            || self::awaitsFinalConfirmation($order);
    }

    /** Finally priced, still measuring, not yet confirmed: the customer (or staff for them) must confirm or decline. */
    public static function awaitsFinalConfirmation(Order $order): bool
    {
        return $order->status === OrderStatus::MEASURING && $order->isFinallyPriced() && ! $order->isFinalConfirmed();
    }

    public function advance(Order $order, User $staff, OrderStatus $to, ?string $note = null): Order
    {
        if (! in_array($to, self::PROGRESS, true)) {
            throw new DomainRuleViolation('Use the accept, reject or cancel action for this status.');
        }

        return $this->status->handle($order, $to, $staff, $note);
    }

    /** The customer (or staff on their behalf) accepts the final price; required before washing. */
    public function confirmFinalPrice(Order $order, User $by): Order
    {
        if ($by->role->value === 'customer') {
            $this->assertOwner($order, $by);
        }

        return DB::transaction(function () use ($order, $by) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::MEASURING || ! $locked->isFinallyPriced()) {
                throw new DomainRuleViolation('Only a finally priced order that is being measured can be confirmed.');
            }

            if ($locked->isFinalConfirmed()) {
                throw new DomainRuleViolation('The final price is already confirmed.');
            }

            $locked->forceFill(['final_confirmed_at' => now(), 'final_confirmed_by' => $by->id])->save();

            $metadata = ['event' => 'final_price_confirmed', 'final_total' => $locked->final_total, 'on_behalf_of_customer' => $by->role->value !== 'customer'];
            OrderStatusHistory::record($locked, $locked->status, $locked->status, $by, null, $metadata);
            app(AuditLogger::class)->record($by, AuditAction::ORDER_FINAL_CONFIRMED, $locked, $metadata, factoryId: $locked->factory_id);

            return $order->refresh();
        });
    }

    private function assertOwner(Order $order, User $customer): void
    {
        // Callers already scope lookups to the customer; this is the domain's own guard.
        if ($order->factoryCustomer?->user_id !== $customer->id) {
            throw new DomainRuleViolation('This is not your order.');
        }
    }
}
