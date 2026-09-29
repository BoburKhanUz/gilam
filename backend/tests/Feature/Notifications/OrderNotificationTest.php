<?php

namespace Tests\Feature\Notifications;

use App\Domain\Notifications\NotificationPublisher;
use App\Domain\Notifications\NotificationType;
use App\Domain\Notifications\OrderNotifications;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\RecordRefund;
use App\Enums\EmployeeStatus;
use App\Enums\FactoryStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Enums\UserStatus;
use App\Events\Notifications\OrderHistoryRecorded;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Models\UserNotification;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

/** PHASE_13 §18 matrix, D4, D5, D18, D19; C9 (after commit); idempotency. */
class OrderNotificationTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, InspectsNotifications, RefreshDatabase;

    /** @return array{order: Order, customer: User, catalog: array} */
    private function appOrder(?array $catalog = null, ?User $customer = null): array
    {
        $c = $catalog ?? $this->factoryWithCatalog();
        $customer ??= $this->customer(['name' => 'Dilnoza Karimova', 'phone' => '+998901234567']);
        $id = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders",
            ['items' => $this->referenceItems($c)]), 201)['order']['id'];

        return ['order' => Order::withoutGlobalScopes()->findOrFail($id), 'customer' => $customer, 'catalog' => $c];
    }

    private function workflow(): OrderWorkflow
    {
        return $this->app->make(OrderWorkflow::class);
    }

    private function toPriced(Order $order): Order
    {
        $owner = $order->factory->owner;
        $this->workflow()->accept($order, $owner);
        foreach ([OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            $this->workflow()->advance($order->fresh(), $owner, $status);
        }
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);

        return $order->fresh();
    }

    public function test_a_customer_app_order_notifies_the_owner_and_order_staff_with_the_order_identity_only(): void
    {
        $c = $this->factoryWithCatalog();
        $viewer = $this->employeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $noAccess = $this->employeeOf($c['factory'], [Permission::EXPENSES_VIEW]);
        $inactive = $this->employeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $inactive->forceFill(['status' => EmployeeStatus::INACTIVE])->save();
        $suspended = $this->employeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $suspended->user->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $deleted = $this->employeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $deleted->delete();
        $otherFactory = $this->factoryWithCatalog()['factory'];
        $otherViewer = $this->employeeOf($otherFactory, [Permission::ORDERS_VIEW]);

        ['order' => $order, 'customer' => $customer] = $this->appOrder($c);
        $customer->forceFill(['name' => 'Dilnoza Karimova'])->save();
        $this->addressOf($customer, ['address_line' => 'Yunusobod 7, 21']);

        $this->assertSame(['order.new'], $this->typesOf($c['factory']->owner));
        $this->assertSame(['order.new'], $this->typesOf($viewer->user));
        foreach ([$noAccess->user, $inactive->user, $suspended->user, $deleted->user, $otherFactory->owner, $otherViewer->user, $customer] as $nobody) {
            $this->assertSame([], $this->typesOf($nobody));
        }

        $n = $this->latestOf($viewer->user, 'order.new');
        $this->assertEquals(['order_id' => $order->id, 'order_number' => $order->order_number, 'status' => 'pending'], $n->data, 'exactly these keys (jsonb orders them itself)');
        $this->assertSame($c['factory']->id, $n->factory_id);
        $raw = json_encode(UserNotification::query()->where('type', 'order.new')->get()->map->getAttributes());
        foreach (['Dilnoza', 'Karimova', '+998901234567', '998901234567', 'Yunusobod'] as $private) {
            $this->assertStringNotContainsString($private, $raw, 'staff notifications never carry the customer\'s name, phone or address');
        }
    }

    public function test_the_customer_hears_every_factory_move_and_staff_hear_the_confirmation(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $order->forceFill(['pickup_required' => true, 'delivery_required' => true])->save();
        $owner = $order->factory->owner;
        $this->workflow()->accept($order, $owner);
        foreach ([OrderStatus::PICKUP, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            $this->workflow()->advance($order->fresh(), $owner, $status);
        }
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);
        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/confirm-final"));
        foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::DELIVERING, OrderStatus::COMPLETED] as $status) {
            $this->workflow()->advance($order->fresh(), $owner, $status, 'Stains on the corner, charge extra');
        }

        $expected = ['order.accepted', 'order.completed', 'order.delivering', 'order.drying', 'order.final_priced', 'order.pickup', 'order.ready', 'order.received', 'order.washing'];
        $this->assertSame($expected, $this->typesOf($customer), 'measuring is not announced; measurement completed = final_priced (D5)');
        $this->assertSame(['order.new', 'order.price_confirmed'], $this->typesOf($owner));

        $priced = $this->latestOf($customer, 'order.final_priced')->data;
        $this->assertEquals([
            'order_id' => $order->id, 'order_number' => $order->order_number, 'factory_name' => $order->factory->display_name,
            'status' => 'measuring', 'final_total' => $order->fresh()->final_total,
        ], $priced);
        $this->assertArrayNotHasKey('final_total', $this->latestOf($customer, 'order.accepted')->data);
        // Later moves carry neither the price nor the staff's operational note.
        $this->assertEquals([
            'order_id' => $order->id, 'order_number' => $order->order_number, 'factory_name' => $order->factory->display_name, 'status' => 'washing',
        ], $this->latestOf($customer, 'order.washing')->data);
        $this->assertStringNotContainsString('charge extra', json_encode(UserNotification::query()->pluck('data')));
    }

    public function test_confirmation_by_staff_on_the_customers_behalf_notifies_nobody_extra(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $order = $this->toPriced($order);
        $this->workflow()->confirmFinalPrice($order, $order->factory->owner);

        $this->assertSame(['order.new'], $this->typesOf($order->factory->owner));
        $this->assertSame(['order.accepted', 'order.final_priced', 'order.received'], $this->typesOf($customer));
    }

    public function test_rejection_cancellation_and_decline_reach_the_other_side_once(): void
    {
        ['order' => $rejected, 'customer' => $customer, 'catalog' => $c] = $this->appOrder();
        $owner = $c['factory']->owner;
        $this->workflow()->reject($rejected, $owner, 'Fully booked');
        $this->assertSame('Fully booked', $this->latestOf($customer, 'order.rejected')->data['reason']);

        ['order' => $byCustomer] = $this->appOrder($c, $customer);
        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$byCustomer->id}/cancel", ['reason' => 'Changed my mind']));
        $n = $this->latestOf($owner, 'order.cancelled_by_customer');
        $this->assertEquals(['order_id' => $byCustomer->id, 'order_number' => $byCustomer->order_number, 'status' => 'cancelled'], $n->data, 'no reason text for staff');

        ['order' => $byStaff] = $this->appOrder($c, $customer);
        $this->workflow()->accept($byStaff, $owner);
        $this->workflow()->cancelByStaff($byStaff->fresh(), $owner, 'Customer not reachable');
        $this->assertSame('Customer not reachable', $this->latestOf($customer, 'order.cancelled')->data['reason']);

        ['order' => $declined] = $this->appOrder($c, $customer);
        $declined = $this->toPriced($declined);
        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$declined->id}/cancel", ['reason' => 'Too expensive']));

        $this->assertSame(['order.cancelled_by_customer', 'order.new', 'order.new', 'order.new', 'order.new', 'order.price_declined'], $this->typesOf($owner),
            'a declined price is one notification, not also a cancellation');
        $this->assertSame(1, UserNotification::query()->for($customer)->where('type', 'order.cancelled')->count(), 'a customer-side cancellation is not echoed back');
    }

    public function test_payment_received_goes_to_the_customer_and_refunds_notify_nobody(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $order = $this->toPriced($order);
        $this->workflow()->confirmFinalPrice($order, $order->factory->owner);
        $payment = $this->app->make(RecordPayment::class)->handle($order->fresh(), 50_000, PaymentMethod::CASH, $order->factory->owner);
        // A refund needs credit: cancel the paid order, then refund it.
        $this->workflow()->cancelByStaff($order->fresh(), $order->factory->owner, 'Customer changed plans');
        $refund = $this->app->make(RecordRefund::class)->handle($order->fresh(), 50_000, PaymentMethod::CASH, $order->factory->owner, 'Refunded');
        $this->assertSame(0, $this->app->make(OrderNotifications::class)->forPayment($refund), 'a refund is not "payment received"');

        $n = $this->latestOf($customer, 'payment.received');
        $this->assertSame($payment->amount, $n->data['amount']);
        $this->assertSame($order->order_number, $n->data['order_number']);
        $this->assertSame(1, UserNotification::query()->for($customer)->where('type', 'payment.received')->count());
        $this->assertSame([], array_values(array_filter($this->typesOf($order->factory->owner), fn ($t) => str_starts_with($t, 'payment'))));
    }

    public function test_walk_in_orders_reach_no_customer_and_linked_manual_orders_do(): void
    {
        $c = $this->factoryWithCatalog();
        $walkIn = $this->manualOrder($c);
        $this->workflow()->accept($walkIn, $c['factory']->owner);

        $customer = $this->customer();
        $linked = $this->manualOrder($c, FactoryCustomerFactory::new()->for($c['factory'])->create(['user_id' => $customer->id]));
        $this->workflow()->accept($linked, $c['factory']->owner);

        // A customer record pointing at a staff account (never created by the
        // app) reaches no one: customer notifications go to customer accounts only.
        $staff = $this->employeeOf($c['factory'], [Permission::EXPENSES_VIEW]);
        $misLinked = $this->manualOrder($c, FactoryCustomerFactory::new()->for($c['factory'])->create(['user_id' => $staff->user->id]));
        $this->workflow()->accept($misLinked, $c['factory']->owner);

        $this->assertSame(['order.accepted'], $this->typesOf($customer));
        $this->assertSame([], $this->typesOf($staff->user));
        $this->assertSame([], $this->typesOf($c['factory']->owner), 'manual orders are not "new orders" for the factory');
        $this->assertSame(1, UserNotification::query()->count());
    }

    public function test_suspended_customers_and_factories_and_owners_receive_nothing(): void
    {
        ['order' => $order, 'customer' => $customer, 'catalog' => $c] = $this->appOrder();
        $customer->forceFill(['status' => UserStatus::SUSPENDED])->save();
        $this->workflow()->accept($order, $c['factory']->owner);
        $this->assertSame([], $this->typesOf($customer));

        $active = $this->customer();
        ['order' => $second] = $this->appOrder($c, $active);
        $c['factory']->owner->forceFill(['status' => UserStatus::SUSPENDED])->save();
        ['order' => $third] = $this->appOrder($c, $active);
        $this->assertSame(['order.new', 'order.new'], $this->typesOf($c['factory']->owner), 'the two orders before the suspension, nothing after');

        $viewer = $this->employeeOf($c['factory'], [Permission::ORDERS_VIEW]);
        $c['factory']->forceFill(['status' => FactoryStatus::SUSPENDED])->save();
        OrderHistoryRecorded::dispatch(OrderStatusHistory::record($third, null, OrderStatus::PENDING, $active, metadata: ['event' => 'created'])->id);
        $this->assertSame([], $this->typesOf($viewer->user), 'staff of a suspended factory get nothing');

        $c['factory']->forceFill(['status' => FactoryStatus::ACTIVE])->save();
        $c['factory']->delete();
        OrderHistoryRecorded::dispatch(OrderStatusHistory::record($third, null, OrderStatus::PENDING, $active, metadata: ['event' => 'created'])->id);
        $this->assertSame([], $this->typesOf($viewer->user), 'nor staff of a deleted factory');
    }

    public function test_nothing_is_published_for_a_rolled_back_change_and_only_after_commit(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $owner = $order->factory->owner;

        DB::beginTransaction();
        OrderStatusHistory::record($order, OrderStatus::PENDING, OrderStatus::ACCEPTED, $owner);
        $this->assertSame([], $this->typesOf($customer), 'not before the commit');
        DB::rollBack();
        $this->assertSame([], $this->typesOf($customer), 'a rolled-back change notifies nobody');

        DB::transaction(function () use ($order, $owner, $customer) {
            OrderStatusHistory::record($order, OrderStatus::PENDING, OrderStatus::ACCEPTED, $owner);
            $this->assertSame([], $this->typesOf($customer));
        });
        $this->assertSame(['order.accepted'], $this->typesOf($customer));
    }

    public function test_the_listener_itself_waits_for_the_commit(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        // Second layer (C9): even an event dispatched immediately is handled
        // by a queued listener only after the commit.
        Event::setTransactionManagerResolver(fn () => null);

        DB::beginTransaction();
        OrderStatusHistory::record($order, OrderStatus::PENDING, OrderStatus::ACCEPTED, $order->factory->owner);
        $this->assertSame([], $this->typesOf($customer), 'not inside the transaction');
        DB::rollBack();
        $this->assertSame([], $this->typesOf($customer));
    }

    public function test_repeated_events_create_each_notification_once(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $this->workflow()->accept($order, $order->factory->owner);
        $row = OrderStatusHistory::withoutGlobalScopes()->where('order_id', $order->id)->latest('id')->first();

        OrderHistoryRecorded::dispatch($row->id);
        OrderHistoryRecorded::dispatch($row->id);
        $this->assertSame(['order.accepted'], $this->typesOf($customer));

        $publisher = $this->app->make(NotificationPublisher::class);
        $this->assertSame(1, $publisher->publish(NotificationType::ORDER_READY, ['order_id' => 1], null, 'test:1', [$customer, $customer]));
        $this->assertSame(0, $publisher->publish(NotificationType::ORDER_READY, ['order_id' => 1], null, 'test:1', [$customer]));
        $this->assertSame(1, UserNotification::query()->for($customer)->where('type', 'order.ready')->count());
    }

    public function test_every_type_has_exactly_one_audience_and_matrix_rows_map_as_approved(): void
    {
        $audiences = [];
        foreach (NotificationType::cases() as $type) {
            $audiences[$type->audience()->value][] = $type->value;
        }
        $this->assertSame(['order.new', 'order.price_confirmed', 'order.price_declined', 'order.cancelled_by_customer'], $audiences['factory_staff']);
        $this->assertSame(['subscription.expiring', 'subscription.expired', 'subscription.payment_recorded'], $audiences['factory_owner']);
        $this->assertCount(12, $audiences['customer']);
    }
}
