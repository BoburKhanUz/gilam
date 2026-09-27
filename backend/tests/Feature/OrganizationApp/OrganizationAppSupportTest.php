<?php

namespace Tests\Feature\OrganizationApp;

use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Models\Factory;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/** Phase 9 backend gaps G1–G6 (docs/architecture/ORGANIZATION_MOBILE_APP.md §3). */
class OrganizationAppSupportTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private const ACTION_KEYS = ['accept', 'reject', 'cancel', 'advance_to', 'confirm_final', 'measure', 'finalize',
        'edit_items', 'edit_estimates', 'update_details', 'discount', 'record_payment'];

    private function workflow(): OrderWorkflow
    {
        return $this->app->make(OrderWorkflow::class);
    }

    private function step(Order $order, OrderStatus ...$to): Order
    {
        foreach ($to as $status) {
            $this->workflow()->advance($order->fresh(), $order->factory->owner, $status);
        }

        return $order->fresh();
    }

    private function measured(Order $order): Order
    {
        $owner = $order->factory->owner;
        $this->workflow()->accept($order, $owner);
        $order = $this->step($order, OrderStatus::RECEIVED, OrderStatus::MEASURING);
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');

        return $order->fresh();
    }

    private function priced(Order $order): Order
    {
        (new FinalizeOrderPricing)->handle($this->measured($order), $order->factory->owner);

        return $order->fresh();
    }

    private function confirmed(Order $order): Order
    {
        $this->workflow()->confirmFinalPrice($this->priced($order), $order->factory->owner);

        return $order->fresh();
    }

    private function pay(Order $order, int $amount): Order
    {
        (new RecordPayment)->handle($order->fresh(), $amount, PaymentMethod::CASH, $order->factory->owner);

        return $order->fresh();
    }

    /**
     * One order in every operationally distinct state (built through the real
     * domain actions).
     *
     * @return array<string, Order>
     */
    private function zoo(array $c): array
    {
        $owner = $c['factory']->owner;
        $o = fn (bool $delivery = false) => $this->manualOrder($c, delivery: $delivery);

        $accepted = $o();
        $this->workflow()->accept($accepted, $owner);
        $withPickup = $this->pickupOrder($c);
        $this->workflow()->accept($withPickup, $owner);
        $onPickup = $this->pickupOrder($c);
        $this->workflow()->accept($onPickup, $owner);
        $cancelled = $o();
        $this->workflow()->cancelByStaff($cancelled, $owner, 'Customer asked');
        $rejected = $o();
        $this->workflow()->reject($rejected, $owner, 'Too busy today');
        $received = $o();
        $this->workflow()->accept($received, $owner);
        $unmeasured = $o();
        $this->workflow()->accept($unmeasured, $owner);

        $completed = $this->step($this->confirmed($o()), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY);
        $completed = $this->step($this->pay($completed, $completed->remaining_amount), OrderStatus::COMPLETED);
        $completedOwing = $this->step($this->confirmed($o()), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::COMPLETED);

        return [
            'pending' => $o(),
            'accepted' => $accepted->fresh(),
            'accepted_with_pickup' => $withPickup->fresh(),
            'on_pickup' => $this->step($onPickup, OrderStatus::PICKUP),
            'received' => $this->step($received, OrderStatus::RECEIVED),
            'measuring_unmeasured' => $this->step($unmeasured, OrderStatus::RECEIVED, OrderStatus::MEASURING),
            'measuring_measured' => $this->measured($o()),
            'awaiting_confirmation' => $this->priced($o()),
            'confirmed' => $this->confirmed($o()),
            'washing' => $this->step($this->confirmed($o()), OrderStatus::WASHING),
            'drying' => $this->step($this->confirmed($o()), OrderStatus::WASHING, OrderStatus::DRYING),
            'ready_delivery' => $this->step($this->confirmed($o(delivery: true)), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY),
            'ready_collection' => $this->step($this->confirmed($o()), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY),
            'ready_paid' => $this->step($this->pay($this->confirmed($o()), 1), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY),
            'delivering' => $this->step($this->confirmed($o(delivery: true)), OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING),
            'completed' => $completed,
            'completed_owing' => $completedOwing,
            'cancelled' => $cancelled->fresh(),
            'rejected' => $rejected->fresh(),
        ];
    }

    private function pickupOrder(array $c): Order
    {
        return $this->app->make(PlaceOrder::class)->handle(FactoryCustomerFactory::new()->for($c['factory'])->create(), OrderSource::MANUAL,
            $c['factory']->owner, $this->referenceItems($c), [
                'pickup_required' => true, 'delivery_required' => false,
                'pickup_address' => ['address_line' => 'Yunusobod 4, 12', 'contact_phone' => '+998901112233'],
            ]);
    }

    private function url(Order $order, string $suffix = ''): string
    {
        return "/api/v1/organization/orders/{$order->id}{$suffix}";
    }

    /** @return array<string, mixed> */
    private function actions(User $user, Order $order): array
    {
        return $this->assertApiSuccess($this->signedInAs($user)->getJson($this->url($order)))['order']['staff_actions'];
    }

    /** Whether the endpoint accepts the request (2xx), rolled back afterwards. */
    private function accepts(User $user, string $method, string $url, array $body = []): bool
    {
        DB::beginTransaction();
        try {
            $status = $this->signedInAs($user)->json($method, $url, $body)->status();
        } finally {
            DB::rollBack();
        }
        $this->assertContains($status, [200, 201, 403, 422], "{$method} {$url}");

        return $status < 300;
    }

    /** @return array<string, bool|list<string>> what each endpoint accepts right now */
    private function probe(User $user, Order $order, array $c): array
    {
        Cache::flush(); // the api rate limiter: this probe sends ~20 requests per order
        $item = $order->items()->orderBy('id')->first();
        $advance = [];
        foreach (OrderWorkflow::PROGRESS as $to) {
            if ($this->accepts($user, 'POST', $this->url($order, '/status'), ['status' => $to->value])) {
                $advance[] = $to->value;
            }
        }
        $itemProbe = fn (string $method, string $suffix, array $body) => $item === null
            ? false : $this->accepts($user, $method, $this->url($order, "/items/{$item->id}{$suffix}"), $body);

        return [
            'accept' => $this->accepts($user, 'POST', $this->url($order, '/accept')),
            'reject' => $this->accepts($user, 'POST', $this->url($order, '/reject'), ['reason' => 'Too busy today']),
            'cancel' => $this->accepts($user, 'POST', $this->url($order, '/cancel'), ['reason' => 'Customer asked']),
            'advance_to' => $advance,
            'confirm_final' => $this->accepts($user, 'POST', $this->url($order, '/confirm-final')),
            'measure' => $itemProbe('POST', '/measurement', ['length' => '3.70', 'width' => '2.30']),
            'finalize' => $this->accepts($user, 'POST', $this->url($order, '/finalize')),
            'edit_items' => $this->accepts($user, 'POST', $this->url($order, '/items'), ['service_id' => $c['blanket']->id, 'quantity' => 1]),
            'edit_estimates' => $itemProbe('PATCH', '', ['length' => '3.70', 'width' => '2.30']),
            'update_details' => $this->accepts($user, 'PATCH', $this->url($order), ['internal_note' => 'Checked']),
            'discount' => $this->accepts($user, 'PUT', $this->url($order, '/discount'), ['discount_type' => 'fixed', 'discount_value' => 1000]),
            'record_payment' => $this->accepts($user, 'POST', $this->url($order, '/payments'), ['amount' => 1000, 'method' => 'cash']),
        ];
    }

    // G1 ────────────────────────────────────────────────────────────────

    public function test_context_names_the_callers_own_factory(): void
    {
        $f = Factory::factory()->create(['display_name' => 'Toza Gilam']);
        $other = Factory::factory()->create();

        $owner = $this->assertApiSuccess($this->asOwnerOf($f)->getJson('/api/v1/organization/context?factory_id='.$other->id));
        $this->assertSame(['id' => $f->id, 'display_name' => 'Toza Gilam', 'status' => 'active'], $owner['factory']);
        $this->assertSame($f->id, $owner['factory_id']);

        // An employee without factory.view still sees the name (not the profile).
        $this->asEmployeeOf($f);
        $employee = $this->assertApiSuccess($this->getJson('/api/v1/organization/context', ['X-Factory-Id' => (string) $other->id]));
        $this->assertSame(['id' => $f->id, 'display_name' => 'Toza Gilam', 'status' => 'active'], $employee['factory']);
        $this->assertSame([], $employee['permissions']);
        $this->assertApiError($this->getJson('/api/v1/organization/profile'), 403);
    }

    // G2 + G3 ───────────────────────────────────────────────────────────

    public function test_summary_counts_and_attention_filter_share_one_definition(): void
    {
        $c = $this->factoryWithCatalog();
        $zoo = $this->zoo($c);
        $this->zoo($this->factoryWithCatalog()); // another factory: never counted

        $summary = $this->assertApiSuccess($this->asOwnerOf($c['factory'])->getJson('/api/v1/organization/orders/summary'))['summary'];

        $this->assertSame(array_map(fn (OrderStatus $s) => $s->value, OrderStatus::cases()), array_keys($summary['by_status']));
        $expectedByStatus = array_fill_keys(array_keys($summary['by_status']), 0);
        foreach ($zoo as $order) {
            $expectedByStatus[$order->status->value]++;
        }
        $this->assertSame($expectedByStatus, $summary['by_status']);

        $expected = [
            'needs_acceptance' => ['pending'],
            'needs_measurement' => ['received', 'measuring_unmeasured', 'measuring_measured'],
            'awaiting_customer_confirmation' => ['awaiting_confirmation'],
            'ready_to_wash' => ['confirmed'],
            'ready_for_delivery' => ['ready_delivery'],
            'ready_for_collection' => ['ready_collection', 'ready_paid'],
            'outstanding_balance' => ['ready_delivery', 'ready_collection', 'ready_paid', 'delivering', 'completed_owing'],
        ];
        $this->assertSame(array_keys($expected), array_keys($summary['attention']));

        foreach ($expected as $category => $names) {
            $ids = array_map(fn (string $n) => $zoo[$n]->id, $names);
            rsort($ids);
            $listed = $this->assertApiSuccess($this->getJson("/api/v1/organization/orders?attention={$category}&per_page=100"))['items'];
            $this->assertSame($ids, array_column($listed, 'id'), $category);
            $this->assertSame(count($ids), $summary['attention'][$category], $category);
        }

        $this->assertApiError($this->getJson('/api/v1/organization/orders?attention=everything'), 422);
        // Combines with the other filters.
        $this->assertSame([$zoo['ready_paid']->id], array_column($this->assertApiSuccess(
            $this->getJson('/api/v1/organization/orders?attention=ready_for_collection&payment_state=partially_paid'))['items'], 'id'));
    }

    public function test_list_rows_carry_the_final_price_flags(): void
    {
        $c = $this->factoryWithCatalog();
        $pending = $this->manualOrder($c);
        $awaiting = $this->priced($this->manualOrder($c));
        $confirmed = $this->confirmed($this->manualOrder($c));

        $rows = collect($this->assertApiSuccess($this->asOwnerOf($c['factory'])->getJson('/api/v1/organization/orders'))['items'])->keyBy('id');
        $this->assertSame([false, false], [$rows[$pending->id]['finally_priced'], $rows[$pending->id]['awaiting_final_confirmation']]);
        $this->assertSame([true, true], [$rows[$awaiting->id]['finally_priced'], $rows[$awaiting->id]['awaiting_final_confirmation']]);
        $this->assertSame([true, false], [$rows[$confirmed->id]['finally_priced'], $rows[$confirmed->id]['awaiting_final_confirmation']]);
    }

    public function test_summary_needs_orders_view_and_uses_constant_queries(): void
    {
        $c = $this->factoryWithCatalog();
        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::PAYMENTS_VIEW])->getJson('/api/v1/organization/orders/summary'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($c['factory'], [Permission::ORDERS_VIEW])->getJson('/api/v1/organization/orders/summary'));
        $this->assertApiError($this->anonymous()->getJson('/api/v1/organization/orders/summary'), 401);
        $this->assertApiError($this->signedInAs($this->customer())->getJson('/api/v1/organization/orders/summary'), 403);

        $count = function () use ($c): int {
            $this->asOwnerOf($c['factory']);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($this->getJson('/api/v1/organization/orders/summary'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        $this->zoo($c);
        $this->assertSame($few, $count());
    }

    // G4 ────────────────────────────────────────────────────────────────

    public function test_staff_actions_equal_what_the_endpoints_accept_in_every_state(): void
    {
        $c = $this->factoryWithCatalog();
        $owner = $c['factory']->owner;

        foreach ($this->zoo($c) as $name => $order) {
            $hint = $this->actions($owner, $order);
            $this->assertSame(self::ACTION_KEYS, array_keys($hint), $name);
            $this->assertSame($this->probe($owner, $order, $c), $hint, $name);
        }
    }

    public function test_staff_actions_follow_the_workflow_conditions(): void
    {
        $c = $this->factoryWithCatalog();
        $zoo = $this->zoo($c);
        $owner = $c['factory']->owner;
        $a = fn (string $name) => $this->actions($owner, $zoo[$name]);

        $this->assertSame([true, true, true, []], array_values(array_slice($a('pending'), 0, 4)));
        $this->assertSame(['received'], $a('accepted')['advance_to'], 'no pickup → straight to received');
        $this->assertSame(['pickup'], $a('accepted_with_pickup')['advance_to'], 'pickup first');
        $this->assertSame([], $a('measuring_unmeasured')['advance_to'], 'washing needs the final price');
        $this->assertSame([true, false], [$a('measuring_unmeasured')['measure'], $a('measuring_unmeasured')['finalize']]);
        $this->assertSame([true, true], [$a('measuring_measured')['measure'], $a('measuring_measured')['finalize']]);
        $awaiting = $a('awaiting_confirmation');
        $this->assertSame([[], true, false, false, false], [$awaiting['advance_to'], $awaiting['confirm_final'], $awaiting['measure'], $awaiting['edit_items'], $awaiting['discount']]);
        $this->assertSame(['washing'], $a('confirmed')['advance_to']);
        $this->assertSame(['delivering'], $a('ready_delivery')['advance_to'], 'delivery first');
        $this->assertSame(['completed'], $a('ready_collection')['advance_to']);
        $this->assertSame([false, false, false, []], array_values(array_slice($a('completed'), 0, 4)));
        $this->assertFalse($a('completed')['record_payment'], 'nothing left to pay');
        $this->assertTrue($a('completed_owing')['record_payment']);
        $this->assertFalse($a('cancelled')['record_payment']);
    }

    public function test_staff_actions_follow_the_callers_permissions(): void
    {
        $c = $this->factoryWithCatalog();
        $f = $c['factory'];
        $measuring = $this->measured($this->manualOrder($c));
        $pending = $this->manualOrder($c);
        $accepted = $this->manualOrder($c);
        $this->workflow()->accept($accepted, $f->owner);
        $this->assertSame(['received'], $this->actions($f->owner, $accepted)['advance_to']);

        $viewer = $this->employeeOf($f, [Permission::ORDERS_VIEW])->user;
        foreach ([$measuring, $pending, $accepted] as $order) {
            $none = $this->actions($viewer, $order);
            $this->assertSame([], $none['advance_to']);
            $this->assertSame([], array_keys(array_filter(array_diff_key($none, ['advance_to' => true]))), 'a viewer can do nothing');
            $this->assertSame($this->probe($viewer, $order, $c), $none, 'and every endpoint refuses (403)');
        }

        $dispatcher = $this->employeeOf($f, [Permission::ORDERS_VIEW, Permission::ORDERS_STATUS_UPDATE])->user;
        $this->assertSame([true, true, true, false], array_values(array_intersect_key($this->actions($dispatcher, $pending), array_flip(['accept', 'reject', 'cancel', 'measure']))));
        $this->assertSame($this->probe($dispatcher, $pending, $c), $this->actions($dispatcher, $pending));

        $measurer = $this->employeeOf($f, [Permission::ORDERS_VIEW, Permission::ORDERS_MEASURE])->user;
        $m = $this->actions($measurer, $measuring);
        $this->assertSame([true, true, false, []], [$m['measure'], $m['finalize'], $m['cancel'], $m['advance_to']]);
        $this->assertSame($this->probe($measurer, $measuring, $c), $m);

        // A discount needs orders.update AND pricing.manage.
        $editor = $this->employeeOf($f, [Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE])->user;
        $this->assertSame([true, false], [$this->actions($editor, $pending)['edit_items'], $this->actions($editor, $pending)['discount']]);
        $this->assertSame($this->probe($editor, $pending, $c), $this->actions($editor, $pending));
        $pricer = $this->employeeOf($f, [Permission::ORDERS_VIEW, Permission::ORDERS_UPDATE, Permission::PRICING_MANAGE])->user;
        $this->assertTrue($this->actions($pricer, $pending)['discount']);

        $cashier = $this->employeeOf($f, [Permission::ORDERS_VIEW, Permission::PAYMENTS_CREATE])->user;
        $this->assertSame([true, false], [$this->actions($cashier, $pending)['record_payment'], $this->actions($cashier, $pending)['update_details']]);
        $this->assertSame($this->probe($cashier, $pending, $c), $this->actions($cashier, $pending));
    }

    public function test_customers_never_receive_staff_actions(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $id = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders",
            ['items' => $this->referenceItems($c)]), 201)['order']['id'];

        $order = $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$id}"))['order'];
        $this->assertArrayNotHasKey('staff_actions', $order);
        $this->assertArrayHasKey('customer_actions', $order);
    }

    // G5 ────────────────────────────────────────────────────────────────

    public function test_activity_feed_lists_the_factorys_order_events(): void
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer(['first_name' => 'Dilnoza', 'last_name' => 'Karimova']);
        $appOrderId = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders",
            ['items' => $this->referenceItems($c)]), 201)['order']['id'];
        $appOrder = Order::withoutGlobalScopes()->findOrFail($appOrderId);
        $this->priced($appOrder);
        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$appOrderId}/confirm-final"));
        $manual = $this->manualOrder($c, FactoryCustomerFactory::new()->for($c['factory'])->create(['name' => 'Walk In']));
        $this->workflow()->cancelByStaff($manual, $c['factory']->owner, 'Customer asked');
        $this->manualOrder($this->factoryWithCatalog()); // another factory

        $feed = $this->assertApiSuccess($this->asOwnerOf($c['factory'])->getJson('/api/v1/organization/activity?per_page=100'))['items'];
        $this->assertSame(OrderStatusHistoryIds::of($c['factory']), array_column($feed, 'id'), 'own events only, newest first');

        $cancel = $feed[0];
        $this->assertSame(['cancelled', 'Customer asked', 'Walk In', $manual->order_number, 'factory_owner'],
            [$cancel['status'], $cancel['note'], $cancel['order']['customer_name'], $cancel['order']['order_number'], $cancel['actor']['role']]);
        $this->assertSame($c['factory']->owner->name, $cancel['actor']['name']);

        $byCustomer = $this->assertApiSuccess($this->getJson('/api/v1/organization/activity?actor=customer'))['items'];
        $this->assertSame(['final_price_confirmed', 'created'], array_column($byCustomer, 'event'));
        $this->assertSame(['customer', 'customer'], array_column(array_column($byCustomer, 'actor'), 'role'));
        $this->assertSame($appOrder->fresh()->final_total, $byCustomer[0]['final_total']);
        $this->assertNull($byCustomer[1]['final_total']);

        $byStaff = $this->assertApiSuccess($this->getJson('/api/v1/organization/activity?actor=staff&per_page=100'))['items'];
        $this->assertCount(count($feed) - 2, $byStaff);
        $this->assertNotContains('customer', array_column(array_column($byStaff, 'actor'), 'role'));

        $this->assertApiError($this->getJson('/api/v1/organization/activity?actor=robot'), 422);
        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::PAYMENTS_VIEW])->getJson('/api/v1/organization/activity'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($c['factory'], [Permission::ORDERS_VIEW])->getJson('/api/v1/organization/activity'));
    }

    public function test_activity_feed_uses_constant_queries(): void
    {
        $c = $this->factoryWithCatalog();
        $this->manualOrder($c);
        $count = function () use ($c): int {
            $this->asOwnerOf($c['factory']);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($this->getJson('/api/v1/organization/activity'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $few = $count();
        $this->zoo($c);
        $this->assertSame($few, $count());
    }

    // G6 ────────────────────────────────────────────────────────────────

    public function test_payments_journal_filters_and_totals(): void
    {
        $c = $this->factoryWithCatalog();
        $f = $c['factory'];
        $owner = $f->owner;
        $customer = FactoryCustomerFactory::new()->for($f)->create(['name' => 'Aziza Yusupova']);
        $a = $this->manualOrder($c, $customer);
        $b = $this->manualOrder($c);
        $record = fn (Order $o, int $amount, PaymentMethod $m, string $at) => $this->travelTo(CarbonImmutable::parse($at, 'Asia/Tashkent'),
            fn () => (new RecordPayment)->handle($o->fresh(), $amount, $m, $owner));
        $yesterday = $record($a, 10_000, PaymentMethod::CASH, '2026-09-26 23:59:00');
        $morning = $record($a, 20_000, PaymentMethod::CARD, '2026-09-27 00:00:00');
        $evening = $record($b, 30_000, PaymentMethod::CASH, '2026-09-27 23:59:59');
        // A failed card attempt at the very start of the next day: listed, never counted.
        $failed = Payment::withoutGlobalScopes()->forceCreate([
            'factory_id' => $f->id, 'order_id' => $b->id, 'type' => 'payment', 'method' => 'card', 'status' => 'failed',
            'amount' => 7_000, 'paid_at' => CarbonImmutable::parse('2026-09-28 00:00:00', 'Asia/Tashkent')->utc(),
        ]);
        $foreign = $this->manualOrder($this->factoryWithCatalog());
        (new RecordPayment)->handle($foreign, 5_000, PaymentMethod::CASH, $foreign->factory->owner);

        $journal = fn (string $q = '') => $this->assertApiSuccess($this->asOwnerOf($f)->getJson('/api/v1/organization/payments'.$q));

        $all = $journal();
        $this->assertSame([$failed->id, $evening->id, $morning->id, $yesterday->id], array_column($all['items'], 'id'), 'own payments, newest first');
        $this->assertSame(['payments' => 60_000, 'refunds' => 0, 'net' => 60_000, 'count' => 3], $all['totals'], 'completed rows only');
        $this->assertSame('failed', $all['items'][0]['status']);
        $row = $all['items'][2];
        $this->assertSame([$a->order_number, 'card', 20_000, 'payment', 'completed', ['id' => $customer->id, 'name' => 'Aziza Yusupova']],
            [$row['order_number'], $row['method'], $row['amount'], $row['type'], $row['status'], $row['customer']]);

        $today = $journal('?from=2026-09-27&to=2026-09-27');
        $this->assertSame([$evening->id, $morning->id], array_column($today['items'], 'id'), 'business-timezone day, next midnight excluded');
        $this->assertSame(50_000, $today['totals']['payments']);
        $cash = $journal('?from=2026-09-27&to=2026-09-27&method=cash');
        $this->assertSame([[$evening->id], 30_000], [array_column($cash['items'], 'id'), $cash['totals']['net']]);
        $this->assertSame([], $journal('?type=refund')['items']);
        $this->assertSame(0, $journal('?type=refund')['totals']['count']);

        $paged = $this->asOwnerOf($f)->getJson('/api/v1/organization/payments?per_page=1&page=2');
        $this->assertSame([$evening->id], array_column($this->assertApiSuccess($paged)['items'], 'id'));
        $this->assertSame(4, $paged->json('meta.pagination.total'));
        $this->assertSame(60_000, $paged->json('data.totals.payments'), 'totals cover the whole filter, not the page');

        foreach (['?from=2026-09-27', '?to=2026-09-27', '?from=2026-09-28&to=2026-09-27', '?method=bitcoin', '?type=gift', '?from=27.09.2026&to=27.09.2026'] as $bad) {
            $this->assertApiError($this->asOwnerOf($f)->getJson('/api/v1/organization/payments'.$bad), 422);
        }
    }

    public function test_payments_journal_permission_and_constant_queries(): void
    {
        $c = $this->factoryWithCatalog();
        $f = $c['factory'];
        $this->assertApiError($this->asEmployeeOf($f, [Permission::ORDERS_VIEW, Permission::PAYMENTS_CREATE])->getJson('/api/v1/organization/payments'), 403);
        $this->assertApiSuccess($this->asEmployeeOf($f, [Permission::PAYMENTS_VIEW])->getJson('/api/v1/organization/payments'));
        $this->assertApiError($this->signedInAs($this->customer())->getJson('/api/v1/organization/payments'), 403);

        $count = function () use ($f): int {
            $this->asOwnerOf($f);
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($this->getJson('/api/v1/organization/payments'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $this->pay($this->manualOrder($c), 1_000);
        $few = $count();
        foreach (range(1, 4) as $i) {
            $this->pay($this->manualOrder($c), 1_000 * $i);
        }
        $this->assertSame($few, $count());
        $this->assertSame(5, Payment::withoutGlobalScopes()->where('factory_id', $f->id)->count());
    }
}

/** The ids of a factory's status-history rows, newest first (test helper). */
final class OrderStatusHistoryIds
{
    /** @return list<int> */
    public static function of(Factory $factory): array
    {
        return OrderStatusHistory::withoutGlobalScopes()->where('factory_id', $factory->id)
            ->orderByDesc('id')->pluck('id')->all();
    }
}
