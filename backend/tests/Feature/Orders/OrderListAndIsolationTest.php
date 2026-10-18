<?php

namespace Tests\Feature\Orders;

use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class OrderListAndIsolationTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    /** FINAL_SYSTEM_CHECK.md C7: a cancelled or rejected order nothing was paid on is neither paid nor owing. */
    public function test_a_cancelled_or_rejected_order_without_payments_has_no_payment_state(): void
    {
        $c = $this->factoryWithCatalog();
        $owner = $c['factory']->owner;
        $workflow = $this->app->make(OrderWorkflow::class);
        $paid = $this->manualOrder($c);
        (new RecordPayment)->handle($paid, 108_200, PaymentMethod::CASH, $owner);
        $cancelled = $workflow->cancelByStaff($this->manualOrder($c), $owner, 'The customer changed their mind');
        $rejected = $workflow->reject($this->manualOrder($c), $owner, 'Fully booked');
        $refundable = $this->manualOrder($c);
        (new RecordPayment)->handle($refundable, 50_000, PaymentMethod::CASH, $owner);
        $refundable = $workflow->cancelByStaff($refundable, $owner, 'Washed elsewhere');

        $api = $this->asEmployeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $rows = collect($this->assertApiSuccess($api->getJson('/api/v1/organization/orders'))['items'])->keyBy('id');
        $this->assertSame([null, null, 'overpaid', 'paid'], [$rows[$cancelled->id]['payment_state'],
            $rows[$rejected->id]['payment_state'], $rows[$refundable->id]['payment_state'], $rows[$paid->id]['payment_state']]);
        foreach ([$cancelled, $rejected] as $order) {
            $this->assertNull($this->assertApiSuccess($api->getJson("/api/v1/organization/orders/{$order->id}"))['order']['payment']['state']);
            $this->assertNull($this->assertApiSuccess($api->getJson("/api/v1/organization/orders/{$order->id}/calculation"))['calculation']['payment']['state']);
        }

        $ids = fn (string $query) => array_column($this->assertApiSuccess($api->getJson('/api/v1/organization/orders'.$query))['items'], 'id');
        $this->assertSame([$paid->id], $ids('?payment_state=paid'), 'neither the cancelled nor the rejected order');
        $this->assertSame([$refundable->id], $ids('?payment_state=overpaid'), 'the money paid on a cancelled order is owed back');
        $this->assertSame([], $ids('?payment_state=unpaid'));
    }

    public function test_filters_search_and_pagination(): void
    {
        $c = $this->factoryWithCatalog();
        $alisher = FactoryCustomerFactory::new()->for($c['factory'])->create(['name' => 'Alisher Karimov', 'phone' => '+998901234567']);
        $pending = $this->manualOrder($c, $alisher);
        $paid = $this->manualOrder($c);
        (new RecordPayment)->handle($paid, 108_200, PaymentMethod::CASH, $c['factory']->owner);
        $partial = $this->manualOrder($c);
        (new RecordPayment)->handle($partial, 1_000, PaymentMethod::CASH, $c['factory']->owner);
        $rejected = $this->manualOrder($c);
        $this->app->make(OrderWorkflow::class)->reject($rejected, $c['factory']->owner, 'Fully booked');
        $blanketOrder = $this->app->make(PlaceOrder::class)->handle(
            FactoryCustomerFactory::new()->for($c['factory'])->create(), OrderSource::MANUAL, $c['factory']->owner,
            [['service_id' => $c['blanket']->id, 'quantity' => '1']], []);
        $this->manualOrder($this->factoryWithCatalog()); // another factory's order never appears

        $api = $this->asEmployeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $ids = fn (string $query) => array_column($this->assertApiSuccess($api->getJson('/api/v1/organization/orders'.$query))['items'], 'id');

        $this->assertSame([$blanketOrder->id, $rejected->id, $partial->id, $paid->id, $pending->id], $ids(''));
        $this->assertSame([$rejected->id], $ids('?status=rejected'));
        $this->assertEqualsCanonicalizing([$rejected->id, $pending->id, $paid->id, $partial->id, $blanketOrder->id], $ids('?status=pending,rejected'));
        $this->assertSame([$pending->id], $ids('?factory_customer_id='.$alisher->id));
        $this->assertSame([$pending->id], $ids('?search=karimov'));
        $this->assertSame([$pending->id], $ids('?search=90 123 45'));
        $this->assertSame([$paid->id], $ids('?search='.$paid->order_number));
        $this->assertSame([$paid->id], $ids('?order_number='.strtolower($paid->order_number)));
        $this->assertSame([$paid->id], $ids('?payment_state=paid&status=pending'));
        $this->assertSame([$partial->id], $ids('?payment_state=partially_paid'));
        $this->assertSame([$blanketOrder->id, $pending->id], $ids('?payment_state=unpaid'));
        $this->assertSame([$blanketOrder->id, $partial->id, $pending->id], $ids('?balance=outstanding'));
        $this->assertSame([$blanketOrder->id], $ids('?service_id='.$c['blanket']->id));
        $this->assertSame([], $ids('?source=app'));
        $this->assertSame([], $ids('?from='.now()->addDays(2)->format('Y-m-d')));
        $this->assertCount(5, $ids('?from='.now()->subDay()->format('Y-m-d').'&to='.now()->addDay()->format('Y-m-d')));

        $page = $this->assertApiSuccess($api->getJson('/api/v1/organization/orders?per_page=2&page=2'));
        $this->assertSame([$partial->id, $paid->id], array_column($page['items'], 'id'));
        $this->assertSame(['current_page' => 2, 'per_page' => 2, 'total' => 5, 'last_page' => 3],
            array_intersect_key($api->getJson('/api/v1/organization/orders?per_page=2&page=2')->json('meta.pagination'), array_flip(['current_page', 'per_page', 'total', 'last_page'])));

        $row = $this->assertApiSuccess($api->getJson('/api/v1/organization/orders?status=rejected'))['items'][0];
        $this->assertSame(['rejected', 0, 0, null, 2], [$row['status'], $row['remaining_amount'], $row['credit_amount'], $row['payment_state'], $row['items_count']]);

        foreach (['?status=bogus', '?payment_state=free', '?from=2026-13-01', '?from=2026-05-02&to=2026-05-01', '?per_page=101', '?source=web', '?balance=all'] as $bad) {
            $this->assertApiError($api->getJson('/api/v1/organization/orders'.$bad), 422);
        }
        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::CUSTOMERS_VIEW])->getJson('/api/v1/organization/orders'), 403);
    }

    public function test_list_query_count_does_not_grow_with_rows(): void
    {
        $c = $this->factoryWithCatalog();
        $this->manualOrder($c);
        $this->manualOrder($c);

        $count = function () use ($c): int {
            $api = $this->asOwnerOf($c['factory']);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($api->getJson('/api/v1/organization/orders'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $few = $count();
        foreach (range(1, 8) as $i) {
            $this->manualOrder($c);
        }
        $this->assertSame($few, $count());
    }

    public function test_detail_query_count_does_not_grow_with_items(): void
    {
        $c = $this->factoryWithCatalog();
        $small = $this->manualOrder($c);
        $large = $this->app->make(PlaceOrder::class)->handle(
            FactoryCustomerFactory::new()->for($c['factory'])->create(), OrderSource::MANUAL, $c['factory']->owner,
            array_fill(0, 12, ['service_id' => $c['blanket']->id, 'quantity' => '1']), []);
        $this->app->make(OrderWorkflow::class)->accept($large, $c['factory']->owner);

        $count = function (Order $order) use ($c): int {
            $api = $this->asOwnerOf($c['factory']);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($api->getJson("/api/v1/organization/orders/{$order->id}"));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $this->assertSame($count($small), $count($large));
    }

    public function test_other_factories_orders_items_and_payments_are_not_found(): void
    {
        $mine = $this->factoryWithCatalog();
        $theirs = $this->factoryWithCatalog();
        $foreign = $this->manualOrder($theirs);
        $foreignItem = $foreign->items()->first();
        $own = $this->manualOrder($mine);
        $snapshot = fn () => [Order::withoutGlobalScopes()->find($foreign->id)->only(['status', 'estimated_total', 'paid_amount', 'internal_note', 'delivery_required']),
            DB::table('order_items')->where('order_id', $foreign->id)->count(), DB::table('payments')->count(), DB::table('order_status_histories')->where('order_id', $foreign->id)->count()];
        $before = $snapshot();
        $api = $this->asOwnerOf($mine['factory']);
        $base = "/api/v1/organization/orders/{$foreign->id}";

        foreach ([
            ['getJson', $base, []], ['patchJson', $base, ['internal_note' => 'x']], ['putJson', "{$base}/discount", ['discount_type' => null]],
            ['postJson', "{$base}/items", ['service_id' => $mine['blanket']->id]], ['patchJson', "{$base}/items/{$foreignItem->id}", ['quantity' => '1']],
            ['deleteJson', "{$base}/items/{$foreignItem->id}", []], ['postJson', "{$base}/items/{$foreignItem->id}/measurement", ['length' => '1', 'width' => '1']],
            ['postJson', "{$base}/finalize", []], ['postJson', "{$base}/accept", []], ['postJson', "{$base}/reject", ['reason' => 'Nope nope']],
            ['postJson', "{$base}/cancel", ['reason' => 'Nope nope']], ['postJson', "{$base}/status", ['status' => 'received']],
            ['postJson', "{$base}/confirm-final", []], ['getJson', "{$base}/payments", []], ['postJson', "{$base}/payments", ['amount' => 1, 'method' => 'cash']],
            // Own order, foreign item.
            ['patchJson', "/api/v1/organization/orders/{$own->id}/items/{$foreignItem->id}", ['quantity' => '1']],
            ['postJson', "/api/v1/organization/orders/{$own->id}/items/{$foreignItem->id}/measurement", ['length' => '1', 'width' => '1']],
        ] as [$method, $url, $body]) {
            $this->assertApiError($api->{$method}($url, $body), 404);
        }

        // A client-supplied factory id or foreign customer never moves an order.
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['factory_id' => $theirs['factory']->id,
            'factory_customer_id' => $foreign->factory_customer_id, 'items' => $this->referenceItems($mine)]), 422);
        $this->assertApiError($api->postJson('/api/v1/organization/orders', ['factory_customer_id' => $foreign->factory_customer_id, 'items' => $this->referenceItems($mine)]), 422);

        $this->assertSame($before, $snapshot());
        $this->assertSame(1, Order::withoutGlobalScopes()->where('factory_id', $mine['factory']->id)->count());
    }

    public function test_suspended_factory_staff_are_locked_out(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $api = $this->asOwnerOf($c['factory']);
        $c['factory']->forceFill(['status' => 'suspended'])->save();

        $this->assertApiError($api->getJson('/api/v1/organization/orders'), 403);
        $this->assertApiError($api->postJson("/api/v1/organization/orders/{$order->id}/accept"), 403);
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_customers_and_admins_cannot_use_the_organization_order_api(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);

        foreach ([$this->customer(), User::factory()->superAdmin()->create()] as $user) {
            $this->assertApiError($this->signedInAs($user)->getJson("/api/v1/organization/orders/{$order->id}"), 403);
            $this->assertApiError($this->signedInAs($user)->postJson("/api/v1/organization/orders/{$order->id}/accept"), 403);
        }
        $this->assertApiError($this->anonymous()->getJson('/api/v1/organization/orders'), 401);
    }
}
