<?php

namespace Tests\Feature\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\Services\ManageService;
use App\Models\AuditLog;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Database\Factories\ServiceFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class CustomerOrderPlacementTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private function place(User $customer, int $factoryId, array $body): TestResponse
    {
        return $this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$factoryId}/orders", $body);
    }

    public function test_a_customer_places_an_order_priced_by_the_engine(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $home = $this->addressOf($customer, ['address_line' => 'Yunusobod 4, 12'], default: true);

        $order = $this->assertApiSuccess($this->place($customer, $c['factory']->id, [
            'items' => $this->referenceItems($c, withDelivery: true),
            'delivery_required' => true, 'delivery_address_id' => $home->id, 'customer_note' => 'Call first',
        ]), 201)['order'];

        $this->assertSame('pending', $order['status']);
        $this->assertSame('app', $order['source']);
        $this->assertMatchesRegularExpression('/^GW-\d{4}-\d{6,}$/', $order['order_number']);
        $this->assertSame(123_200, $order['estimated']['total']);
        $this->assertSame([88_200, 20_000, 15_000], array_column(array_column($order['items'], 'estimate'), 'amount'));
        $this->assertSame(12_000, $order['items'][0]['unit_price']);
        $this->assertSame('Yunusobod 4, 12', $order['delivery_address']['address_line']);
        $this->assertSame($customer->phone, $order['delivery_address']['contact_phone']);
        $this->assertSame('Call first', $order['customer_note']);
        $this->assertArrayNotHasKey('internal_note', $order);
        $this->assertArrayNotHasKey('customer', $order);
        $this->assertSame(['unpaid', 123_200], [$order['payment']['state'], $order['payment']['remaining_amount']]);

        $stored = Order::withoutGlobalScopes()->findOrFail($order['id']);
        $record = FactoryCustomer::withoutGlobalScopes()->findOrFail($stored->factory_customer_id);
        $this->assertSame([$c['factory']->id, $customer->id, 'app'], [$record->factory_id, $record->user_id, $record->source->value]);
        $this->assertSame($home->id, $stored->delivery_address_id);

        $history = OrderStatusHistory::withoutGlobalScopes()->where('order_id', $stored->id)->sole();
        $this->assertSame([null, 'pending', $customer->id, $c['factory']->id], [$history->from_status, $history->to_status->value, $history->changed_by, $history->factory_id]);
        $this->assertSame('customer', $history->metadata['actor_role']);

        $created = AuditLog::where('action', AuditAction::ORDER_CREATED->value)->sole();
        $this->assertSame([$c['factory']->id, $customer->id, 123_200], [$created->factory_id, $created->actor_id, $created->metadata['estimated_total']]);
        $this->assertSame(3, AuditLog::where('action', AuditAction::ORDER_ITEM_ADDED->value)->count());
    }

    public function test_the_client_controls_nothing_financial_or_structural(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $other = $this->factoryWithCatalog();
        $items = $this->referenceItems($c);

        foreach ([
            ['items' => [[...$items[0], 'unit_price' => 1]]],
            ['items' => [[...$items[0], 'amount' => 1]]],
            ['items' => $items, 'total' => 1],
            ['items' => $items, 'subtotal' => 1],
            ['items' => $items, 'status' => 'completed'],
            ['items' => $items, 'factory_id' => $other['factory']->id],
            ['items' => $items, 'customer_id' => 1],
            ['items' => $items, 'factory_customer_id' => 1],
            ['items' => $items, 'order_number' => 'GW-2026-999999'],
            ['items' => $items, 'payment_status' => 'paid'],
            ['items' => $items, 'remaining_amount' => 0],
            ['items' => $items, 'credit_amount' => 5],
            ['items' => $items, 'internal_note' => 'VIP'],
            ['items' => $items, 'discount_type' => 'fixed', 'discount_value' => 50_000],
            ['items' => $items, 'role' => 'factory_owner'],
        ] as $body) {
            // A fresh customer each time: the order limiter allows 10 attempts a minute.
            $this->assertApiError($this->place($this->customer(), $c['factory']->id, $body), 422);
        }

        $this->assertSame(0, Order::withoutGlobalScopes()->count());
        $this->assertNotNull($customer);
    }

    public function test_services_must_be_active_priced_and_this_factorys(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $foreign = $this->factoryWithCatalog()['wash'];
        $unpriced = ServiceFactory::new()->for($c['factory'])->create();
        $inactive = ServiceFactory::new()->for($c['factory'])->priced(5_000)->create();
        $this->app->make(ManageService::class)->setActive($c['factory']->owner, $inactive, false);

        foreach ([$foreign->id, $unpriced->id, $inactive->id, 999_999] as $serviceId) {
            $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => [['service_id' => $serviceId, 'length' => '1', 'width' => '1']]]), 422);
        }
        // Refused by the factory check itself, not only by a later layer (price lookup, composite key).
        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => [['service_id' => $foreign->id, 'length' => '1', 'width' => '1']]]), 422)
            ->assertJsonPath('message', 'One or more services are not offered by this factory.');

        // Extras only: an order needs a cleaning service.
        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => [['service_id' => $c['disinfection']->id]]]), 422);
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
    }

    public function test_measurement_validation(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();

        foreach ([
            [['service_id' => $c['wash']->id, 'length' => '0', 'width' => '2']],
            [['service_id' => $c['wash']->id, 'length' => '-1', 'width' => '2']],
            [['service_id' => $c['wash']->id, 'length' => '3.505', 'width' => '2']],
            [['service_id' => $c['wash']->id, 'length' => '3']],
            [['service_id' => $c['blanket']->id, 'quantity' => '1.5']],
        ] as $items) {
            $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $items]), 422);
        }
    }

    public function test_fulfilment_must_be_offered_and_use_the_customers_own_addresses(): void
    {
        $c = $this->factoryWithCatalog();
        $c['factory']->forceFill(['accepts_pickup' => false])->save();
        $customer = $this->customer();
        $mine = $this->addressOf($customer, default: true);
        $stranger = $this->addressOf($this->customer(), default: true);
        $items = $this->referenceItems($c);

        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $items, 'pickup_required' => true, 'pickup_address_id' => $mine->id]), 422);
        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $items, 'delivery_required' => true]), 422);
        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $items, 'delivery_required' => true, 'delivery_address_id' => $stranger->id]), 422);
        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $this->referenceItems($c, withDelivery: true)]), 422);
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
    }

    public function test_factory_state_and_customer_block(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $body = ['items' => $this->referenceItems($c)];

        $c['factory']->forceFill(['accepts_orders' => false])->save();
        $this->assertApiError($this->place($customer, $c['factory']->id, $body), 422);

        $c['factory']->forceFill(['accepts_orders' => true, 'status' => 'suspended'])->save();
        $this->assertApiError($this->place($customer, $c['factory']->id, $body), 404);
        $this->assertApiError($this->place($customer, 999_999, $body), 404);

        $c['factory']->forceFill(['status' => 'active'])->save();
        $record = $this->app->make(ManageFactoryCustomer::class)->forPlatformCustomer($c['factory']->id, $customer);
        $this->app->make(ManageFactoryCustomer::class)->block($c['factory']->owner, $record, 'Unpaid');
        $this->assertApiError($this->place($customer, $c['factory']->id, $body), 422);

        $this->assertSame(0, Order::withoutGlobalScopes()->count());
    }

    public function test_minimum_order_applies_to_app_orders(): void
    {
        $c = $this->factoryWithCatalog();
        $c['factory']->forceFill(['minimum_order_amount' => 150_000])->save();

        $order = $this->assertApiSuccess($this->place($this->customer(), $c['factory']->id, ['items' => $this->referenceItems($c)]), 201)['order'];

        $this->assertSame([150_000, 41_800, 150_000], [$order['minimum_order_amount'], $order['estimated']['minimum_order_adjustment'], $order['estimated']['total']]);
    }

    public function test_placing_orders_is_rate_limited(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();

        for ($i = 0; $i < 10; $i++) {
            $this->place($customer, $c['factory']->id, ['items' => []]);
        }

        $this->assertApiError($this->place($customer, $c['factory']->id, ['items' => $this->referenceItems($c)]), 429);
    }
}
