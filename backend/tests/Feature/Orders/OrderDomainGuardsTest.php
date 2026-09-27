<?php

namespace Tests\Feature\Orders;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\PlaceOrder;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Models\Order;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * The domain actions defend their rules on their own, independent of the
 * request / controller layer in front of them (defence in depth).
 */
class OrderDomainGuardsTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private function refused(callable $action): void
    {
        try {
            $action();
            $this->fail('The domain accepted a forbidden action.');
        } catch (DomainRuleViolation) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_items_only_from_the_orders_factory(): void
    {
        $c = $this->factoryWithCatalog();
        $foreign = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);

        $this->refused(fn () => (new AddOrderItem)->handle($order, $foreign['blanket'], quantity: '1'));
        $this->refused(fn () => $this->app->make(PlaceOrder::class)->handle(FactoryCustomerFactory::new()->for($c['factory'])->create(),
            OrderSource::MANUAL, $c['factory']->owner, [['service_id' => $foreign['wash']->id, 'length' => '1', 'width' => '1']], []));
        $this->assertSame(2, $order->items()->count());
    }

    public function test_orders_need_a_cleaning_item(): void
    {
        $c = $this->factoryWithCatalog();

        $this->refused(fn () => $this->app->make(PlaceOrder::class)->handle(FactoryCustomerFactory::new()->for($c['factory'])->create(),
            OrderSource::MANUAL, $c['factory']->owner, [['service_id' => $c['disinfection']->id]], []));
        $this->assertSame(0, Order::withoutGlobalScopes()->count());
    }

    public function test_the_progress_action_refuses_decision_statuses(): void
    {
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);

        foreach ([OrderStatus::ACCEPTED, OrderStatus::REJECTED, OrderStatus::CANCELLED] as $status) {
            $this->refused(fn () => $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $c['factory']->owner, $status, 'Some reason'));
        }
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_reasons_are_required_by_the_status_machine(): void
    {
        $order = $this->manualOrder($this->factoryWithCatalog());

        foreach ([OrderStatus::CANCELLED, OrderStatus::REJECTED] as $status) {
            $this->refused(fn () => (new ChangeOrderStatus)->handle($order, $status));
            $this->refused(fn () => (new ChangeOrderStatus)->handle($order, $status, note: '  x  '));
        }
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_customers_act_only_on_their_own_orders(): void
    {
        $c = $this->factoryWithCatalog();
        $owner = $this->customer();
        $stranger = $this->customer();
        $order = $this->app->make(PlaceOrder::class)->handle(
            FactoryCustomerFactory::new()->for($c['factory'])->forUser($owner)->create(), OrderSource::APP, $owner, $this->referenceItems($c), []);

        $this->refused(fn () => $this->app->make(OrderWorkflow::class)->cancelByCustomer($order, $stranger, 'Not mine at all'));
        $this->refused(fn () => $this->app->make(OrderWorkflow::class)->confirmFinalPrice($order, $stranger));
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }
}
