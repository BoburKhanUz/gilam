<?php

namespace Tests\Concerns;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\RecordMeasurement;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;

/** The Phase 6 reference scenario: 3.50 × 2.10 estimate, 3.60 × 2.20 measured. Requires BuildsDomain. */
trait BuildsPricingScenarios
{
    /**
     * Estimate 7.35 m² × 12,000 + disinfection 20,000 + delivery 15,000 = 123,200,
     * in MEASURING, nothing measured yet.
     *
     * @return array{order: Order, carpet: OrderItem, catalog: array<string, mixed>}
     */
    protected function estimatedOrder(?array $catalog = null): array
    {
        $catalog ??= $this->factoryWithCatalog();
        $order = $this->newOrder($catalog['factory'], delivery: true);
        $carpet = (new AddOrderItem)->handle($order, $catalog['wash'], length: '3.50', width: '2.10');
        (new AddOrderItem)->handle($order, $catalog['disinfection'], parent: $carpet);
        (new AddOrderItem)->handle($order, $catalog['delivery']);

        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order->fresh(), $status);
        }

        return ['order' => $order->fresh(), 'carpet' => $carpet, 'catalog' => $catalog];
    }

    protected function measure(OrderItem $item, string $length, string $width): void
    {
        (new RecordMeasurement)->handle($item->fresh(), $item->order->factory->owner, length: $length, width: $width);
    }
}
