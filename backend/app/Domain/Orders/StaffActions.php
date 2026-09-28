<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\PricingUnit;
use App\Models\Order;
use App\Tenancy\FactoryMembership;

/**
 * What the signed-in staff member may do with an order right now (Phase 9,
 * G4): the workflow conditions of the actions themselves, combined with the
 * caller's permissions. A UI hint only — every endpoint still enforces its
 * own rules. Tested to match what the endpoints accept. `update_details`
 * means the order may be edited at all (the internal note always can);
 * fulfilment fields have their own status rules, reported by the endpoint.
 * Reads the loaded `items` relation (the detail loads it).
 */
final class StaffActions
{
    /**
     * `refund` is present only when the order holds credit and the member may
     * record payments; its max_amount is the current credit (server-side).
     *
     * @return array<string, bool|list<string>|array{max_amount: int}>
     */
    public static function for(Order $order, FactoryMembership $membership): array
    {
        $can = fn (Permission $p) => $membership->allows($p);
        $status = $order->status;
        $open = ! $status->isTerminal();
        $moves = $can(Permission::ORDERS_STATUS_UPDATE);
        $measuringUnpriced = $status === OrderStatus::MEASURING && ! $order->isFinallyPriced();

        $actions = [
            'accept' => $moves && $status->canTransitionTo(OrderStatus::ACCEPTED),
            'reject' => $moves && $status->canTransitionTo(OrderStatus::REJECTED),
            'cancel' => $moves && $status->canTransitionTo(OrderStatus::CANCELLED),
            'advance_to' => $moves ? array_values(array_map(
                fn (OrderStatus $s) => $s->value,
                array_filter(
                    $status->allowedTransitions(),
                    fn (OrderStatus $to) => in_array($to, OrderWorkflow::PROGRESS, true) && ChangeOrderStatus::conditionViolation($order, $to) === null,
                ),
            )) : [],
            'confirm_final' => $moves && OrderWorkflow::awaitsFinalConfirmation($order),
            'measure' => $can(Permission::ORDERS_MEASURE) && $measuringUnpriced,
            'finalize' => $can(Permission::ORDERS_MEASURE) && $measuringUnpriced
                // Finalizing measures fixed-price items itself; every other item needs a measurement.
                && $order->items->isNotEmpty()
                && $order->items->every(fn ($item) => $item->pricing_unit === PricingUnit::FIXED || $item->isMeasured()),
            'edit_items' => $can(Permission::ORDERS_UPDATE) && $open && ! $order->isFinallyPriced(),
            'edit_estimates' => $can(Permission::ORDERS_UPDATE) && in_array($status, [OrderStatus::PENDING, OrderStatus::ACCEPTED], true),
            'update_details' => $can(Permission::ORDERS_UPDATE),
            'discount' => $can(Permission::ORDERS_UPDATE) && $can(Permission::PRICING_MANAGE) && ! $order->isFinallyPriced(),
            'record_payment' => $can(Permission::PAYMENTS_CREATE)
                && ! in_array($status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true) && $order->remaining_amount > 0,
        ];

        if ($can(Permission::PAYMENTS_CREATE) && $order->credit_amount > 0) {
            $actions['refund'] = ['max_amount' => (int) $order->credit_amount];
        }

        return $actions;
    }
}
