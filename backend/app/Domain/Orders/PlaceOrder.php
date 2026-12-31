<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\QuoteCalculator;
use App\Domain\ServiceAreas\OrderArea;
use App\Enums\OrderSource;
use App\Enums\ServiceKind;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates an order with its items in one transaction (app or manual —
 * the same pipeline, BUSINESS_RULES §11). The factory is the customer
 * record's; every price is the service's current price, snapshotted on the
 * item; every amount comes from the pricing engine. Nothing money-related
 * is taken from the caller.
 */
final class PlaceOrder
{
    /**
     * @param  list<array{service_id: int, length?: ?string, width?: ?string, quantity?: ?string}>  $items
     * @param  array{pickup_required?: bool, delivery_required?: bool, pickup_address?: ?array, delivery_address?: ?array, pickup_address_id?: ?int, delivery_address_id?: ?int, pickup_district_id?: ?int, delivery_district_id?: ?int, customer_note?: ?string, internal_note?: ?string}  $details
     */
    public function handle(FactoryCustomer $customer, OrderSource $source, ?User $by, array $items, array $details): Order
    {
        $details += ['pickup_required' => false, 'delivery_required' => false, 'pickup_address' => null, 'delivery_address' => null];

        if ($items === [] || count($items) > QuoteCalculator::MAX_ITEMS) {
            throw new DomainRuleViolation('An order needs 1 to '.QuoteCalculator::MAX_ITEMS.' items.');
        }

        $factory = $customer->factory;

        // The owner's "pause new orders" switch and a read-only subscription
        // (D10) stop app orders; staff record manual ones through the
        // organization API, where the subscription gate applies.
        if ($source === OrderSource::APP && ! $factory->acceptsAppOrders()) {
            throw new DomainRuleViolation('This factory is not accepting new orders at the moment.', DomainRuleViolation::FACTORY_NOT_ACCEPTING_ORDERS);
        }
        $ids = array_values(array_unique(array_map(fn (array $i) => (int) $i['service_id'], $items)));
        $services = Service::query()->withoutGlobalScope('factory')->where('factory_id', $factory->id)->whereKey($ids)->get()->keyBy('id');

        if ($services->count() !== count($ids)) {
            throw new DomainRuleViolation('One or more services are not offered by this factory.');
        }

        if ($services->where('kind', ServiceKind::MAIN)->isEmpty()) {
            throw new DomainRuleViolation('An order needs at least one cleaning service.');
        }

        foreach (['pickup', 'delivery'] as $leg) {
            if ($details["{$leg}_required"] && empty($details["{$leg}_address"])) {
                throw new DomainRuleViolation("An address is required for {$leg}.");
            }

            // Staff decide themselves where their own orders go.
            if ($source === OrderSource::APP && $details["{$leg}_required"]) {
                (new OrderArea)->assertServed($factory, $details["{$leg}_district_id"] ?? null);
            }
        }

        return DB::transaction(function () use ($customer, $source, $by, $items, $details, $services, $factory) {
            $order = (new CreateOrder)->handle($customer, $source, $by, $details['pickup_required'], $details['delivery_required']);

            $order->fill([
                'pickup_address' => $details['pickup_required'] ? $details['pickup_address'] : null,
                'delivery_address' => $details['delivery_required'] ? $details['delivery_address'] : null,
                'pickup_address_id' => $details['pickup_required'] ? ($details['pickup_address_id'] ?? null) : null,
                'delivery_address_id' => $details['delivery_required'] ? ($details['delivery_address_id'] ?? null) : null,
                'customer_note' => $details['customer_note'] ?? null,
                'internal_note' => $details['internal_note'] ?? null,
            ])->save();

            foreach ($items as $item) {
                (new AddOrderItem)->handle($order, $services[(int) $item['service_id']],
                    $item['length'] ?? null, $item['width'] ?? null, $item['quantity'] ?? null, by: $by);
            }

            $order->refresh();
            app(AuditLogger::class)->record($by, AuditAction::ORDER_CREATED, $order, [
                'order_number' => $order->order_number, 'source' => $source->value, 'factory_customer_id' => $customer->id,
                'items' => count($items), 'estimated_total' => $order->estimated_total,
                'pickup_required' => $order->pickup_required, 'delivery_required' => $order->delivery_required,
            ], factoryId: $factory->id);

            return $order;
        });
    }
}
