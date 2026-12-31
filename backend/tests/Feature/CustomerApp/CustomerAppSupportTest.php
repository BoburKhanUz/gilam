<?php

namespace Tests\Feature\CustomerApp;

use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\Factory;
use App\Models\Order;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/** Phase 8 backend gaps G1–G6 (docs/architecture/CUSTOMER_MOBILE_APP.md §19). */
class CustomerAppSupportTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    /** @return array{order: Order, customer: User, catalog: array} */
    private function appOrder(?User $customer = null, ?array $catalog = null): array
    {
        $c = $catalog ?? $this->factoryWithCatalog();
        $customer ??= $this->customer();
        $id = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders",
            ['items' => $this->referenceItems($c)]), 201)['order']['id'];

        return ['order' => Order::withoutGlobalScopes()->findOrFail($id), 'customer' => $customer, 'catalog' => $c];
    }

    private function priced(Order $order): Order
    {
        $owner = $order->factory->owner;
        $workflow = $this->app->make(OrderWorkflow::class);
        $workflow->accept($order, $owner);
        $workflow->advance($order->fresh(), $owner, OrderStatus::RECEIVED);
        $workflow->advance($order->fresh(), $owner, OrderStatus::MEASURING);
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);

        return $order->fresh();
    }

    // G1 ────────────────────────────────────────────────────────────────

    public function test_factories_can_be_browsed_and_searched_without_coordinates(): void
    {
        $toza = Factory::factory()->create(['display_name' => 'Toza Gilam', 'city' => 'Toshkent', 'district' => 'Yunusobod']);
        $oq = Factory::factory()->create(['display_name' => 'Oq Uy', 'city' => 'Samarqand', 'district' => 'Markaz']);
        $ali = Factory::factory()->create(['display_name' => 'Ali 100% Clean', 'city' => 'Toshkent', 'district' => 'Chilonzor']);
        Factory::factory()->suspended()->create(['display_name' => 'Toza Suspended']);
        Factory::factory()->create(['display_name' => 'Toza Unlocated', 'latitude' => null, 'longitude' => null]);

        $ids = fn (string $q) => array_column($this->assertApiSuccess($this->anonymous()->getJson('/api/v1/factories'.$q))['items'], 'id');

        $this->assertSame([$ali->id, $oq->id, $toza->id], $ids(''), 'active, located, by name');
        $this->assertSame([$toza->id], $ids('?search=toza'));
        $this->assertSame([$oq->id], $ids('?search=SAMAR'));
        $this->assertSame([$ali->id], $ids('?search=chilon'));
        $this->assertSame([$ali->id], $ids('?search=100%'), 'LIKE wildcards are literal');
        $this->assertSame([], $ids('?search=_'));
        $this->assertSame([$ali->id, $toza->id], $ids('?city=toshkent'));
        $this->assertSame([$toza->id], $ids('?city=Toshkent&search=yunus'));

        $response = $this->anonymous()->getJson('/api/v1/factories?per_page=2&page=2');
        $this->assertSame([$toza->id], array_column($this->assertApiSuccess($response)['items'], 'id'));
        $this->assertSame(3, $response->json('meta.pagination.total'));

        $row = $this->assertApiSuccess($this->anonymous()->getJson('/api/v1/factories?search=toza'))['items'][0];
        foreach (['owner_id', 'legal_name', 'status', 'subscription', 'owner', 'services'] as $private) {
            $this->assertArrayNotHasKey($private, $row);
        }
        $this->assertSame(['id', 'display_name', 'phone', 'open_now', 'accepts_orders', 'working_hours', 'rating'],
            array_values(array_intersect(['id', 'display_name', 'phone', 'open_now', 'accepts_orders', 'working_hours', 'rating'], array_keys($row))));

        foreach (['?per_page=0', '?per_page=101', '?page=0', '?city='.str_repeat('x', 101)] as $bad) {
            $this->assertApiError($this->anonymous()->getJson('/api/v1/factories'.$bad), 422);
        }
    }

    public function test_factory_list_query_count_does_not_grow(): void
    {
        Factory::factory()->count(2)->create();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($this->anonymous()->getJson('/api/v1/factories'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        Factory::factory()->count(10)->create();
        $this->assertSame($few, $count());
    }

    // G2 ────────────────────────────────────────────────────────────────

    public function test_order_list_carries_payment_state_and_splits_open_and_closed(): void
    {
        $c = $this->factoryWithCatalog();
        ['order' => $pending, 'customer' => $customer] = $this->appOrder(catalog: $c);
        ['order' => $cancelled] = $this->appOrder($customer, $c);
        ['order' => $partial] = $this->appOrder($customer, $c);
        (new RecordPayment)->handle($partial, 50_000, PaymentMethod::CASH, $c['factory']->owner);
        $this->app->make(OrderWorkflow::class)->cancelByCustomer($cancelled, $customer, 'Changed my mind');
        ['order' => $awaiting] = $this->appOrder($customer, $c);
        $awaiting = $this->priced($awaiting);

        $api = $this->signedInAs($customer);
        $rows = collect($this->assertApiSuccess($api->getJson('/api/v1/customer/orders'))['items'])->keyBy('id');

        $this->assertSame(['unpaid', false], [$rows[$pending->id]['payment_state'], $rows[$pending->id]['awaiting_final_confirmation']]);
        $this->assertSame('partially_paid', $rows[$partial->id]['payment_state']);
        // A cancelled order owes nothing and was not paid: no payment state (FINAL_SYSTEM_CHECK.md C7).
        $this->assertNull($rows[$cancelled->id]['payment_state']);
        $this->assertTrue($rows[$awaiting->id]['awaiting_final_confirmation']);

        $ids = fn (string $q) => array_column($this->assertApiSuccess($api->getJson('/api/v1/customer/orders'.$q))['items'], 'id');
        $this->assertSame([$awaiting->id, $partial->id, $pending->id], $ids('?state=open'));
        $this->assertSame([$cancelled->id], $ids('?state=closed'));
        $this->assertApiError($api->getJson('/api/v1/customer/orders?state=all'), 422);
    }

    // G3 ────────────────────────────────────────────────────────────────

    public function test_customer_actions_follow_the_workflow_rules(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $api = $this->signedInAs($customer);
        $actions = fn () => $this->assertApiSuccess($api->getJson("/api/v1/customer/orders/{$order->id}"))['order']['customer_actions'];
        $owner = $order->factory->owner;
        $workflow = $this->app->make(OrderWorkflow::class);

        $this->assertSame(['can_cancel' => true, 'cancel_declines_final_price' => false, 'can_confirm_final' => false, 'can_review' => false], $actions());
        $workflow->accept($order, $owner);
        $this->assertTrue($actions()['can_cancel']);
        $workflow->advance($order->fresh(), $owner, OrderStatus::RECEIVED);
        $this->assertSame(['can_cancel' => false, 'cancel_declines_final_price' => false, 'can_confirm_final' => false, 'can_review' => false], $actions());
        $workflow->advance($order->fresh(), $owner, OrderStatus::MEASURING);
        $this->assertFalse($actions()['can_cancel'], 'not before the final price exists');
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);
        $this->assertSame(['can_cancel' => true, 'cancel_declines_final_price' => true, 'can_confirm_final' => true, 'can_review' => false], $actions());
        $workflow->confirmFinalPrice($order->fresh(), $customer);
        $this->assertSame(['can_cancel' => false, 'cancel_declines_final_price' => false, 'can_confirm_final' => false, 'can_review' => false], $actions());

        $staffView = $this->assertApiSuccess($this->asOwnerOf($order->factory)->getJson("/api/v1/organization/orders/{$order->id}"))['order'];
        $this->assertArrayNotHasKey('customer_actions', $staffView);
    }

    // G4 ────────────────────────────────────────────────────────────────

    public function test_notifications_are_the_customers_own_order_events(): void
    {
        $c = $this->factoryWithCatalog();
        ['order' => $order, 'customer' => $customer] = $this->appOrder(catalog: $c);
        $order = $this->priced($order);
        ['order' => $cancelled] = $this->appOrder($customer, $c);
        $this->app->make(OrderWorkflow::class)->cancelByCustomer($cancelled, $customer, 'Changed my mind');
        $this->appOrder(catalog: $c); // another customer's order
        $walkIn = $this->manualOrder($c, FactoryCustomerFactory::new()->for($c['factory'])->create(['phone' => $customer->phone]));
        $this->app->make(OrderWorkflow::class)->accept($walkIn, $c['factory']->owner);
        $order->forceFill(['internal_note' => 'Secret stain notes'])->save();
        $this->app->make(OrderWorkflow::class)->cancelByStaff($order->fresh(), $c['factory']->owner, 'Customer declined by phone');

        $response = $this->signedInAs($customer)->getJson('/api/v1/customer/notifications?per_page=50');
        $items = $this->assertApiSuccess($response)['items'];

        $this->assertSame([$order->id, $cancelled->id, $cancelled->id, $order->id, $order->id, $order->id, $order->id, $order->id],
            array_column(array_column($items, 'order'), 'id'), 'own orders only, newest first');
        $this->assertSame(['status_changed', 'status_changed', 'created', 'final_priced', 'status_changed', 'status_changed', 'status_changed', 'created'],
            array_column($items, 'event'));
        $this->assertSame(['cancelled', 'Customer declined by phone', null], [$items[0]['status'], $items[0]['reason'], $items[0]['final_total']]);
        $this->assertSame(['measuring', 'measuring', 115_040], [$items[3]['status'], $items[3]['previous_status'], $items[3]['final_total']]);
        $this->assertSame($order->order_number, $items[3]['order']['order_number']);
        $this->assertSame($c['factory']->display_name, $items[3]['order']['factory']['display_name']);
        $this->assertNull($items[1]['final_total']);
        foreach ($items as $item) {
            $this->assertArrayNotHasKey('changed_by', $item);
            $this->assertArrayNotHasKey('actor_role', $item);
        }
        $this->assertStringNotContainsString('Secret stain', $response->getContent());
        $this->assertSame(8, $response->json('meta.pagination.total'));

        $this->assertApiError($this->asOwnerOf($c['factory'])->getJson('/api/v1/customer/notifications'), 403);
        $this->assertApiError($this->anonymous()->getJson('/api/v1/customer/notifications'), 401);
        $this->assertSame([], $this->assertApiSuccess($this->signedInAs($this->customer())->getJson('/api/v1/customer/notifications'))['items']);
    }

    public function test_notifications_never_show_operational_notes(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $workflow = $this->app->make(OrderWorkflow::class);
        $workflow->accept($order, $order->factory->owner);
        $workflow->advance($order->fresh(), $order->factory->owner, OrderStatus::RECEIVED, 'Left at the back door, stains on fringe');

        $response = $this->signedInAs($customer)->getJson('/api/v1/customer/notifications');
        $items = $this->assertApiSuccess($response)['items'];

        $this->assertSame(['received', null], [$items[0]['status'], $items[0]['reason']]);
        $this->assertStringNotContainsString('back door', $response->getContent());
    }

    public function test_notification_query_count_does_not_grow(): void
    {
        $c = $this->factoryWithCatalog();
        ['customer' => $customer] = $this->appOrder(catalog: $c);
        $count = function () use ($customer): int {
            $api = $this->signedInAs($customer);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($api->getJson('/api/v1/customer/notifications'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        foreach (range(1, 4) as $i) {
            $this->appOrder($customer, $this->factoryWithCatalog());
        }
        $this->assertSame($few, $count());
    }

    // G5 ────────────────────────────────────────────────────────────────

    public function test_refusals_the_app_must_explain_carry_a_code(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $record = app(ManageFactoryCustomer::class)->forPlatformCustomer($c['factory']->id, $customer);
        $record->forceFill(['status' => 'blocked', 'blocked_at' => now()])->save();
        $url = "/api/v1/customer/factories/{$c['factory']->id}/orders";

        $this->assertApiError($this->signedInAs($customer)->postJson($url, ['items' => $this->referenceItems($c)]), 422)
            ->assertJsonPath('code', 'customer_blocked');

        $c['factory']->forceFill(['accepts_orders' => false])->save();
        $this->assertApiError($this->signedInAs($this->customer())->postJson($url, ['items' => $this->referenceItems($c)]), 422)
            ->assertJsonPath('code', 'factory_not_accepting_orders');

        // Other rule violations keep the plain envelope.
        ['order' => $order, 'customer' => $other] = $this->appOrder();
        $this->app->make(OrderWorkflow::class)->accept($order, $order->factory->owner);
        $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $order->factory->owner, OrderStatus::RECEIVED);
        $response = $this->assertApiError($this->signedInAs($other)->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'Too late now']), 422);
        $this->assertArrayNotHasKey('code', $response->json());
    }

    // G6 ────────────────────────────────────────────────────────────────

    public function test_order_detail_names_the_factory_phone(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();

        $data = $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order'];
        $this->assertSame(['id' => $order->factory->id, 'display_name' => $order->factory->display_name, 'phone' => $order->factory->phone], $data['factory']);

        $order->factory->forceFill(['status' => 'suspended'])->save();
        $this->assertSame($order->factory->phone, $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order']['factory']['phone']);
    }
}
