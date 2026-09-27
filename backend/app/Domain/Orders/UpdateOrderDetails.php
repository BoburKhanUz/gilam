<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\ServiceKind;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Staff edits of an order's non-financial details under the editability
 * matrix (docs/architecture/ORDER_MANAGEMENT.md §5). Money never changes
 * here; audited with the changed fields.
 */
final class UpdateOrderDetails
{
    /** @param array<string, mixed> $data pickup_required, delivery_required, pickup_address, delivery_address, internal_note, factory_customer_id */
    public function handle(Order $order, User $by, array $data): Order
    {
        return DB::transaction(function () use ($order, $by, $data) {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $early = in_array($order->status, [OrderStatus::PENDING, OrderStatus::ACCEPTED], true);
            $factory = $order->factory;

            foreach (['pickup_required', 'delivery_required', 'pickup_address', 'factory_customer_id'] as $field) {
                if (array_key_exists($field, $data) && ! $early) {
                    throw new DomainRuleViolation("{$field} can only change while the order is pending or accepted.");
                }
            }

            if (array_key_exists('delivery_address', $data)
                && ($order->status->isTerminal() || $order->status === OrderStatus::DELIVERING)) {
                throw new DomainRuleViolation('The delivery address can no longer change.');
            }

            if (array_key_exists('factory_customer_id', $data)) {
                if ($order->source !== OrderSource::MANUAL) {
                    throw new DomainRuleViolation('The customer of an app order cannot be changed.');
                }

                $customer = FactoryCustomer::query()->where('factory_id', $order->factory_id)->find($data['factory_customer_id'])
                    ?? throw new DomainRuleViolation('Unknown customer.');

                if ($customer->isBlocked()) {
                    throw new DomainRuleViolation('This customer is blocked by the factory.');
                }

                $order->factory_customer_id = $customer->id;
            }

            $pickup = (bool) ($data['pickup_required'] ?? $order->pickup_required);
            $delivery = (bool) ($data['delivery_required'] ?? $order->delivery_required);

            if ($pickup && ! $order->pickup_required && ! $factory->accepts_pickup) {
                throw new DomainRuleViolation('This factory does not offer pickup.');
            }

            if ($delivery && ! $order->delivery_required && ! $factory->accepts_delivery) {
                throw new DomainRuleViolation('This factory does not offer delivery.');
            }

            if (! $pickup && ! $delivery && $order->items()->where('kind', ServiceKind::DELIVERY->value)->exists()) {
                throw new DomainRuleViolation('Remove the pickup/delivery charge before switching off pickup and delivery.');
            }

            $order->pickup_required = $pickup;
            $order->delivery_required = $delivery;

            foreach (['pickup_address', 'delivery_address', 'internal_note'] as $field) {
                if (array_key_exists($field, $data)) {
                    $order->{$field} = $data[$field];
                }
            }

            foreach (['pickup' => $pickup, 'delivery' => $delivery] as $leg => $required) {
                if (! $required) {
                    $order->{"{$leg}_address"} = null;
                    $order->{"{$leg}_address_id"} = null;
                } elseif (empty($order->{"{$leg}_address"})) {
                    throw new DomainRuleViolation("An address is required for {$leg}.");
                }
            }

            $changed = array_keys($order->getDirty());
            // Values only for non-private fields; addresses and notes are recorded by name.
            $changes = array_intersect_key(AuditLogger::changes($order), array_flip(['pickup_required', 'delivery_required', 'factory_customer_id']));

            if ($changed !== []) {
                $order->save();
                app(AuditLogger::class)->record($by, AuditAction::ORDER_UPDATED, $order, ['fields' => $changed, 'changes' => $changes],
                    factoryId: $order->factory_id);
            }

            return $order->refresh();
        });
    }
}
