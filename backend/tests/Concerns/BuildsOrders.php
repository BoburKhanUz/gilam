<?php

namespace Tests\Concerns;

use App\Domain\Orders\PlaceOrder;
use App\Enums\OrderSource;
use App\Models\FactoryCustomer;
use App\Models\Order;
use Database\Factories\FactoryCustomerFactory;

/** Orders through the real Phase 7 pipeline. Requires BuildsDomain. */
trait BuildsOrders
{
    /** @return array<string, mixed> the reference request: 3.50 × 2.10 + disinfection (+ delivery when asked) */
    protected function referenceItems(array $catalog, bool $withDelivery = false): array
    {
        return [
            ['service_id' => $catalog['wash']->id, 'length' => '3.50', 'width' => '2.10'],
            ['service_id' => $catalog['disinfection']->id],
            ...($withDelivery ? [['service_id' => $catalog['delivery']->id]] : []),
        ];
    }

    protected function manualOrder(array $catalog, ?FactoryCustomer $customer = null, bool $delivery = false): Order
    {
        $customer ??= FactoryCustomerFactory::new()->for($catalog['factory'])->create();

        return $this->app->make(PlaceOrder::class)->handle($customer, OrderSource::MANUAL, $catalog['factory']->owner,
            $this->referenceItems($catalog, $delivery), [
                'pickup_required' => false, 'delivery_required' => $delivery,
                'pickup_address' => null,
                'delivery_address' => $delivery ? ['address_line' => 'Chilonzor 9, 14', 'contact_phone' => '+998901112233'] : null,
            ]);
    }
}
