<?php

namespace Tests\Feature\Orders;

use App\Domain\Audit\AuditAction;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class StaffOrderWorkflowTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private function url(Order|int $order, string $suffix = ''): string
    {
        $id = $order instanceof Order ? $order->id : $order;

        return "/api/v1/organization/orders/{$id}{$suffix}";
    }

    public function test_full_manual_lifecycle_through_the_api_with_least_privilege_staff(): void
    {
        $c = $this->factoryWithCatalog();
        $f = $c['factory'];
        $walkIn = FactoryCustomerFactory::new()->for($f)->create(['name' => 'Walk In']);
        $clerk = $this->employeeOf($f, [Permission::ORDERS_CREATE, Permission::ORDERS_VIEW]);
        $dispatcher = $this->employeeOf($f, [Permission::ORDERS_STATUS_UPDATE, Permission::ORDERS_VIEW]);
        $measurer = $this->employeeOf($f, [Permission::ORDERS_MEASURE, Permission::ORDERS_VIEW]);
        $cashier = $this->employeeOf($f, [Permission::PAYMENTS_CREATE, Permission::PAYMENTS_VIEW]);

        $created = $this->assertApiSuccess($this->signedInAs($clerk->user)->postJson('/api/v1/organization/orders', [
            'factory_customer_id' => $walkIn->id,
            'items' => $this->referenceItems($c, withDelivery: true),
            'delivery_required' => true,
            'delivery_address' => ['address_line' => 'Chilonzor 9, 14', 'latitude' => 41.28, 'longitude' => 69.2, 'contact_phone' => '+998 90 111 22 33'],
            'internal_note' => 'Called at 10:00',
        ]), 201)['order'];
        $order = Order::withoutGlobalScopes()->findOrFail($created['id']);
        $this->assertSame(['manual', 123_200, 'Walk In', 'Called at 10:00', '+998901112233'],
            [$created['source'], $created['estimated']['total'], $created['customer']['name'], $created['internal_note'], $created['delivery_address']['contact_phone']]);

        // Each step needs its own permission.
        $this->assertApiError($this->signedInAs($clerk->user)->postJson($this->url($order, '/accept')), 403);
        $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/accept')));
        $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/status'), ['status' => 'received']));
        $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/status'), ['status' => 'measuring']));

        $carpet = $order->items()->orderBy('id')->first();
        $this->assertApiError($this->signedInAs($dispatcher->user)->postJson($this->url($order, "/items/{$carpet->id}/measurement"), ['length' => '3.60', 'width' => '2.20']), 403);
        $measured = $this->assertApiSuccess($this->signedInAs($measurer->user)->postJson($this->url($order, "/items/{$carpet->id}/measurement"), ['length' => 3.6, 'width' => 2.2]))['order'];
        $this->assertSame(['3.60', '2.20', '7.9200', 95_040], array_values($measured['items'][0]['final']));
        $priced = $this->assertApiSuccess($this->signedInAs($measurer->user)->postJson($this->url($order, '/finalize')))['order'];
        $this->assertSame([123_200, 130_040, 6_840], [$priced['estimated']['total'], $priced['final']['total'], $priced['difference']]);

        $this->assertApiError($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/status'), ['status' => 'washing']), 422);
        $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/confirm-final')));
        foreach (['washing', 'drying', 'ready', 'delivering'] as $status) {
            $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/status'), ['status' => $status]));
        }

        $paid = $this->assertApiSuccess($this->signedInAs($cashier->user)->postJson($this->url($order, '/payments'), ['amount' => 130_040, 'method' => 'cash']), 201);
        $this->assertSame('paid', $paid['order']['payment']['state']);

        $done = $this->assertApiSuccess($this->signedInAs($dispatcher->user)->postJson($this->url($order, '/status'), ['status' => 'completed']))['order'];
        $this->assertSame('completed', $done['status']);
        $this->assertNotNull($done['completed_at']);
        $this->assertSame([], $done['allowed_transitions']);

        $history = OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->orderBy('id')->get();
        $this->assertSame(['pending', 'accepted', 'received', 'measuring', 'measuring', 'measuring', 'washing', 'drying', 'ready', 'delivering', 'completed'],
            $history->map(fn ($h) => $h->to_status->value)->all());
        $this->assertTrue($history->every(fn ($h) => $h->factory_id === $f->id));

        $actions = AuditLog::where('factory_id', $f->id)->pluck('action')->unique()->values()->all();
        foreach ([AuditAction::ORDER_CREATED, AuditAction::ORDER_ITEM_ADDED, AuditAction::ORDER_STATUS_CHANGED, AuditAction::ORDER_MEASUREMENT_RECORDED,
            AuditAction::ORDER_FINAL_PRICED, AuditAction::ORDER_FINAL_CONFIRMED, AuditAction::PAYMENT_RECORDED] as $expected) {
            $this->assertContains($expected->value, $actions);
        }
    }

    public function test_completion_does_not_require_full_payment(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $owner = $c['factory']->owner;
        $api = $this->asOwnerOf($c['factory']);

        $api->postJson($this->url($order, '/accept'));
        foreach (['received', 'measuring'] as $s) {
            $api->postJson($this->url($order, '/status'), ['status' => $s]);
        }
        $api->postJson($this->url($order, "/items/{$order->items()->orderBy('id')->first()->id}/measurement"), ['length' => '3.50', 'width' => '2.10']);
        $api->postJson($this->url($order, '/finalize'));
        $api->postJson($this->url($order, '/confirm-final'));
        foreach (['washing', 'drying', 'ready'] as $s) {
            $this->assertApiSuccess($api->postJson($this->url($order, '/status'), ['status' => $s]));
        }

        $done = $this->assertApiSuccess($api->postJson($this->url($order, '/status'), ['status' => 'completed']))['order'];
        $this->assertSame(['completed', 108_200, 'unpaid'], [$done['status'], $done['payment']['remaining_amount'], $done['payment']['state']]);
        $this->assertNotNull($owner);
    }

    public function test_reject_and_cancel_need_a_reason_and_are_terminal(): void
    {
        $c = $this->factoryWithCatalog();
        $api = $this->asOwnerOf($c['factory']);
        $rejected = $this->manualOrder($c);
        $cancelled = $this->manualOrder($c);

        $this->assertApiError($api->postJson($this->url($rejected, '/reject')), 422);
        $this->assertApiError($api->postJson($this->url($rejected, '/reject'), ['reason' => 'x']), 422);
        $data = $this->assertApiSuccess($api->postJson($this->url($rejected, '/reject'), ['reason' => 'Fully booked']))['order'];
        $this->assertSame(['rejected', 'Fully booked'], [$data['status'], $data['cancellation_reason']]);

        $this->assertApiSuccess($api->postJson($this->url($cancelled, '/accept')));
        $this->assertApiSuccess($api->postJson($this->url($cancelled, '/cancel'), ['reason' => 'Customer unreachable']));

        foreach ([$rejected, $cancelled] as $closed) {
            $this->assertApiError($api->postJson($this->url($closed, '/accept')), 422);
            $this->assertApiError($api->postJson($this->url($closed, '/status'), ['status' => 'received']), 422);
            $this->assertApiError($api->postJson($this->url($closed, '/cancel'), ['reason' => 'Again please']), 422);
            $this->assertApiError($api->postJson($this->url($closed, '/items'), ['service_id' => $c['disinfection']->id]), 422);
            $this->assertApiError($api->deleteJson($this->url($closed, '/items/'.$closed->items()->where('kind', 'additional')->value('id'))), 422);
            $this->assertApiError($api->patchJson($this->url($closed), ['delivery_required' => true]), 422);
        }

        // Rejecting is only possible while pending.
        $accepted = $this->manualOrder($c);
        $api->postJson($this->url($accepted, '/accept'));
        $this->assertApiError($api->postJson($this->url($accepted, '/reject'), ['reason' => 'Too late now']), 422);
    }

    public function test_invalid_jumps_and_misused_status_endpoint(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $api = $this->asOwnerOf($c['factory']);

        foreach (['washing', 'completed', 'ready', 'pickup'] as $jump) {
            $this->assertApiError($api->postJson($this->url($order, '/status'), ['status' => $jump]), 422);
        }
        foreach (['accepted', 'rejected', 'cancelled', 'pending', 'bogus'] as $dedicated) {
            $this->assertApiError($api->postJson($this->url($order, '/status'), ['status' => $dedicated]), 422);
        }
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
        $this->assertSame(1, OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->count());
    }

    public function test_items_add_update_remove_and_locks(): void
    {
        $c = $this->factoryWithCatalog();
        $foreign = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $otherOrder = $this->manualOrder($c);
        $api = $this->asOwnerOf($c['factory']);
        [$carpet, $extra] = $order->items()->orderBy('id')->get()->all();

        $data = $this->assertApiSuccess($api->postJson($this->url($order, '/items'), ['service_id' => $c['blanket']->id, 'quantity' => '2']), 201)['order'];
        $this->assertSame(108_200 + 70_000, $data['estimated']['total']);
        $blanket = end($data['items']);

        $data = $this->assertApiSuccess($api->patchJson($this->url($order, "/items/{$carpet->id}"), ['length' => '4.00', 'width' => '3.00']))['order'];
        $this->assertSame([144_000, 12_000], [$data['items'][0]['estimate']['amount'], $data['items'][0]['unit_price']]);

        $this->assertApiSuccess($api->deleteJson($this->url($order, "/items/{$blanket['id']}")));
        $this->assertApiError($api->deleteJson($this->url($order, "/items/{$carpet->id}")), 422); // last cleaning item
        $this->assertSame(164_000, $order->fresh()->estimated_total);

        // Client money on items is refused.
        $this->assertApiError($api->postJson($this->url($order, '/items'), ['service_id' => $c['blanket']->id, 'unit_price' => 1]), 422);
        $this->assertApiError($api->patchJson($this->url($order, "/items/{$carpet->id}"), ['length' => '1', 'width' => '1', 'amount' => 1]), 422);
        // Another factory's service, a delivery charge without delivery, an item of another order.
        $this->assertApiError($api->postJson($this->url($order, '/items'), ['service_id' => $foreign['wash']->id, 'length' => '1', 'width' => '1']), 422);
        $this->assertApiError($api->postJson($this->url($order, '/items'), ['service_id' => $c['delivery']->id]), 422);
        $this->assertApiError($api->deleteJson($this->url($order, '/items/'.$otherOrder->items()->first()->id)), 404);

        // Estimates are editable only while pending/accepted; items only until final pricing.
        $api->postJson($this->url($order, '/accept'));
        $api->postJson($this->url($order, '/status'), ['status' => 'received']);
        $this->assertApiError($api->patchJson($this->url($order, "/items/{$carpet->id}"), ['length' => '1', 'width' => '1']), 422);
        $api->postJson($this->url($order, '/status'), ['status' => 'measuring']);
        $api->postJson($this->url($order, "/items/{$carpet->id}/measurement"), ['length' => '4.00', 'width' => '3.00']);
        $api->postJson($this->url($order, '/finalize'));
        $this->assertApiError($api->postJson($this->url($order, '/items'), ['service_id' => $c['blanket']->id]), 422);
        $this->assertApiError($api->deleteJson($this->url($order, "/items/{$extra->id}")), 422);
        $this->assertApiError($api->postJson($this->url($order, "/items/{$carpet->id}/measurement"), ['length' => '1', 'width' => '1']), 422);
        $this->assertSame(1, AuditLog::where('action', AuditAction::ORDER_ITEM_REMOVED->value)->count());
        $this->assertSame(1, AuditLog::where('action', AuditAction::ORDER_ITEM_UPDATED->value)->count());
    }

    public function test_discount_needs_pricing_manage_and_fits_the_base(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c); // 88,200 + 20,000

        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::ORDERS_UPDATE])->putJson($this->url($order, '/discount'), ['discount_type' => 'percent', 'discount_value' => 1_000]), 403);
        $data = $this->assertApiSuccess($this->asEmployeeOf($c['factory'], [Permission::ORDERS_UPDATE, Permission::PRICING_MANAGE])
            ->putJson($this->url($order, '/discount'), ['discount_type' => 'percent', 'discount_value' => 1_000]))['order'];
        $this->assertSame([10_820, 97_380], [$data['estimated']['discount'], $data['estimated']['total']]);

        $this->assertApiError($this->asOwnerOf($c['factory'])->putJson($this->url($order, '/discount'), ['discount_type' => 'fixed', 'discount_value' => 108_201]), 422);
        $this->assertSame(0, $this->assertApiSuccess($this->asOwnerOf($c['factory'])->putJson($this->url($order, '/discount'), ['discount_type' => null]))['order']['estimated']['discount']);
        $this->assertSame(2, AuditLog::where('action', AuditAction::ORDER_DISCOUNT_CHANGED->value)->count());
    }

    public function test_editability_matrix(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $api = $this->asOwnerOf($c['factory']);
        $other = FactoryCustomerFactory::new()->for($c['factory'])->create();
        $foreign = FactoryCustomerFactory::new()->for(Factory::factory()->create())->create();

        // Delivery on, with an address; the delivery charge line is then allowed.
        $this->assertApiError($api->patchJson($this->url($order), ['delivery_required' => true]), 422);
        $this->assertApiSuccess($api->patchJson($this->url($order), ['delivery_required' => true, 'delivery_address' => ['address_line' => 'Sergeli 5']]));
        $this->assertApiSuccess($api->postJson($this->url($order, '/items'), ['service_id' => $c['delivery']->id]), 201);
        $this->assertApiError($api->patchJson($this->url($order), ['delivery_required' => false]), 422);

        // Customer of a manual order; never another factory's record.
        $this->assertSame($other->id, $this->assertApiSuccess($api->patchJson($this->url($order), ['factory_customer_id' => $other->id]))['order']['customer']['id']);
        $this->assertApiError($api->patchJson($this->url($order), ['factory_customer_id' => $foreign->id]), 422);

        // Server fields are refused.
        foreach (['status' => 'completed', 'customer_note' => 'x', 'order_number' => 'X', 'total' => 1, 'factory_id' => 1, 'customer_id' => 1] as $field => $value) {
            $this->assertApiError($api->patchJson($this->url($order), [$field => $value]), 422);
        }

        // After pickup/receipt, fulfilment flags and customer are locked; the internal note never is.
        $api->postJson($this->url($order, '/accept'));
        $api->postJson($this->url($order, '/status'), ['status' => 'received']);
        $this->assertApiError($api->patchJson($this->url($order), ['delivery_required' => false]), 422);
        $this->assertApiError($api->patchJson($this->url($order), ['factory_customer_id' => $order->factory_customer_id]), 422);
        $this->assertApiSuccess($api->patchJson($this->url($order), ['delivery_address' => ['address_line' => 'Yakkasaroy 1']]));
        $this->assertApiSuccess($api->patchJson($this->url($order), ['internal_note' => 'Fragile fringe']));
        $this->assertSame('Fragile fringe', $order->fresh()->internal_note);
        $this->assertGreaterThanOrEqual(4, AuditLog::where('action', AuditAction::ORDER_UPDATED->value)->count());
    }

    public function test_the_customer_of_an_app_order_cannot_be_changed(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $id = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders", ['items' => $this->referenceItems($c)]), 201)['order']['id'];
        $walkIn = FactoryCustomerFactory::new()->for($c['factory'])->create();

        $this->assertApiError($this->asOwnerOf($c['factory'])->patchJson($this->url($id), ['factory_customer_id' => $walkIn->id]), 422);
    }

    public function test_manual_orders_for_registered_and_blocked_records(): void
    {
        $c = $this->factoryWithCatalog();
        $registered = FactoryCustomerFactory::new()->for($c['factory'])->forUser($this->customer())->create();
        $blocked = FactoryCustomerFactory::new()->for($c['factory'])->create();
        $blocked->forceFill(['status' => 'blocked', 'blocked_at' => now()])->save();
        $foreign = FactoryCustomerFactory::new()->for($this->factoryWithCatalog()['factory'])->create();
        $api = $this->asOwnerOf($c['factory']);

        $this->assertApiSuccess($api->postJson('/api/v1/organization/orders', ['factory_customer_id' => $registered->id, 'items' => $this->referenceItems($c)]), 201);
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['factory_customer_id' => $blocked->id, 'items' => $this->referenceItems($c)]), 422);
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['factory_customer_id' => $foreign->id, 'items' => $this->referenceItems($c)]), 422);
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['items' => $this->referenceItems($c)]), 422);
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['factory_customer_id' => $registered->id, 'items' => $this->referenceItems($c), 'delivery_required' => true]), 422);
        $this->assertSame(1, Order::withoutGlobalScopes()->count());
    }

    public function test_payments_through_the_order(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c); // 108,200
        $api = $this->asOwnerOf($c['factory']);

        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 108_201, 'method' => 'cash']), 422);
        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 0, 'method' => 'cash']), 422);
        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 100, 'method' => 'barter']), 422);
        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 100, 'method' => 'cash', 'status' => 'failed']), 422);
        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 100.5, 'method' => 'cash']), 422);

        $partial = $this->assertApiSuccess($api->postJson($this->url($order, '/payments'), ['amount' => 50_000, 'method' => 'card', 'reference' => 'POS-1']), 201);
        $this->assertSame(['partially_paid', 58_200], [$partial['order']['payment']['state'], $partial['order']['payment']['remaining_amount']]);
        $this->assertCount(1, $this->assertApiSuccess($api->getJson($this->url($order, '/payments')))['payments']);

        // Cancelled: owes nothing, prepayment becomes credit, no further payments.
        $api->postJson($this->url($order, '/cancel'), ['reason' => 'Customer moved away']);
        $this->assertSame([0, 50_000], [$order->fresh()->remaining_amount, $order->fresh()->credit_amount]);
        $this->assertApiError($api->postJson($this->url($order, '/payments'), ['amount' => 1, 'method' => 'cash']), 422);

        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::PAYMENTS_VIEW])->postJson($this->url($order, '/payments'), ['amount' => 1, 'method' => 'cash']), 403);
    }
}
