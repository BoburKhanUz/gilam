<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\DomainRuleViolation;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Opens an order in PENDING for a factory's customer record and writes the
 * first status-history row. The factory comes from the customer record,
 * never from client input. (Customer and manual order flows: PlaceOrder.)
 */
final class CreateOrder
{
    public function handle(
        FactoryCustomer $customer,
        OrderSource $source,
        ?User $createdBy,
        bool $pickupRequired = false,
        bool $deliveryRequired = false,
    ): Order {
        $factory = $customer->factory;

        if ($customer->isBlocked()) {
            throw new DomainRuleViolation('This customer is blocked by the factory and cannot place new orders.', DomainRuleViolation::CUSTOMER_BLOCKED);
        }

        if ($pickupRequired && ! $factory->accepts_pickup) {
            throw new DomainRuleViolation('This factory does not offer pickup.');
        }

        if ($deliveryRequired && ! $factory->accepts_delivery) {
            throw new DomainRuleViolation('This factory does not offer delivery.');
        }

        return DB::transaction(function () use ($customer, $factory, $source, $createdBy, $pickupRequired, $deliveryRequired) {
            $order = new Order;
            $order->forceFill([
                'factory_id' => $customer->factory_id,
                'factory_customer_id' => $customer->id,
                'source' => $source,
                'status' => OrderStatus::PENDING,
                'pickup_required' => $pickupRequired,
                'delivery_required' => $deliveryRequired,
                'created_by' => $createdBy?->id,
                // The factory's minimum at this moment; later setting changes never touch this order.
                'minimum_order_amount' => (int) $factory->minimum_order_amount,
            ])->save();

            OrderStatusHistory::record($order, null, OrderStatus::PENDING, $createdBy, metadata: ['event' => 'created', 'source' => $source->value]);

            return $order;
        });
    }
}
