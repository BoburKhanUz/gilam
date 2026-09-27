<?php

namespace Database\Factories;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\FactoryCustomer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An empty PENDING order. Add items through App\Domain\Orders\AddOrderItem so
 * snapshots and totals stay consistent.
 *
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    protected $model = Order::class;

    public function definition(): array
    {
        return [
            'factory_customer_id' => FactoryCustomerFactory::new(),
            // The customer record's factory — composite FK requires they match.
            'factory_id' => fn (array $attributes) => FactoryCustomer::withoutGlobalScopes()->withTrashed()->find($attributes['factory_customer_id'])->factory_id,
            'source' => OrderSource::MANUAL,
            'status' => OrderStatus::PENDING,
        ];
    }
}
