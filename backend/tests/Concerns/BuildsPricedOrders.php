<?php

namespace Tests\Concerns;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Enums\OrderStatus;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Service;

/** Orders taken through the real lifecycle. Requires BuildsDomain. */
trait BuildsPricedOrders
{
    /**
     * 3.15 × 4.10 m carpet (12.915 m² × 12,000) + disinfection 20,000 + delivery
     * 15,000 = 189,980 UZS final, in status "measuring" (or completed).
     *
     * @param  array{factory: Factory, wash: Service, disinfection: Service, delivery: Service}  $catalog
     */
    protected function pricedOrder(array $catalog, ?FactoryCustomer $customer = null, bool $complete = false): Order
    {
        $factory = $catalog['factory'];
        $order = $this->newOrder($factory, $customer, delivery: true);
        $carpet = (new AddOrderItem)->handle($order, $catalog['wash'], length: '3', width: '4');
        (new AddOrderItem)->handle($order, $catalog['disinfection'], parent: $carpet);
        (new AddOrderItem)->handle($order, $catalog['delivery']);

        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order, $status);
        }

        (new RecordMeasurement)->handle($carpet, $factory->owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order, $factory->owner);

        if ($complete) {
            app(OrderWorkflow::class)->confirmFinalPrice($order->fresh(), $factory->owner);
            foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING, OrderStatus::COMPLETED] as $status) {
                (new ChangeOrderStatus)->handle($order->fresh(), $status);
            }
        }

        return $order->fresh();
    }
}
