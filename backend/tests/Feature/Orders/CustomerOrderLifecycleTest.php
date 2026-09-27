<?php

namespace Tests\Feature\Orders;

use App\Domain\Audit\AuditAction;
use App\Domain\DomainRuleViolation;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

class CustomerOrderLifecycleTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    /** @return array{order: Order, customer: User, catalog: array} */
    private function appOrder(): array
    {
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $id = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders",
            ['items' => $this->referenceItems($c)]), 201)['order']['id'];

        return ['order' => Order::withoutGlobalScopes()->findOrFail($id), 'customer' => $customer, 'catalog' => $c];
    }

    /** Staff take the order through to MEASURING, measure 3.60 × 2.20 and price it (130,040 − 15,000 delivery-free = 115,040). */
    private function priced(Order $order): Order
    {
        $owner = $order->factory->owner;
        $workflow = $this->app->make(OrderWorkflow::class);
        $workflow->accept($order, $owner);
        foreach ([OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            $workflow->advance($order->fresh(), $owner, $status);
        }
        (new RecordMeasurement)->handle($order->items()->orderBy('id')->first(), $owner, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $owner);

        return $order->fresh();
    }

    public function test_the_customer_sees_their_order_without_internal_details(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $order->forceFill(['internal_note' => 'Suspicious stains, charge extra'])->save();
        $this->app->make(OrderWorkflow::class)->accept($order, $order->factory->owner);
        $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $order->factory->owner, OrderStatus::RECEIVED, 'Left at the back door');

        $response = $this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}");
        $data = $this->assertApiSuccess($response)['order'];

        $this->assertSame(['pending', 'accepted', 'received'], array_column($data['history'], 'to_status'));
        $this->assertNull($data['history'][2]['note'], 'operational notes stay internal');
        $this->assertArrayNotHasKey('changed_by', $data['history'][1]);
        $this->assertArrayNotHasKey('internal_note', $data);
        $this->assertArrayNotHasKey('customer', $data);
        $this->assertArrayNotHasKey('measured_by', $data['items'][0]);
        $this->assertStringNotContainsString('charge extra', $response->getContent());
        $this->assertStringNotContainsString('back door', $response->getContent());
    }

    public function test_other_customers_orders_are_not_found(): void
    {
        ['order' => $order] = $this->appOrder();
        $stranger = $this->customer();
        $walkIn = $this->manualOrder($this->factoryWithCatalog());

        foreach ([$order, $walkIn] as $target) {
            $this->assertApiError($this->signedInAs($stranger)->getJson("/api/v1/customer/orders/{$target->id}"), 404);
            $this->assertApiError($this->signedInAs($stranger)->postJson("/api/v1/customer/orders/{$target->id}/cancel", ['reason' => 'Not mine']), 404);
            $this->assertApiError($this->signedInAs($stranger)->postJson("/api/v1/customer/orders/{$target->id}/confirm-final"), 404);
        }
        $this->assertSame(OrderStatus::PENDING, $order->fresh()->status);
    }

    public function test_the_customer_cancels_before_the_factory_has_the_carpets(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();

        $this->assertApiError($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/cancel"), 422);
        $data = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'Changed my mind']))['order'];

        $this->assertSame('cancelled', $data['status']);
        $this->assertSame('Changed my mind', $data['cancellation_reason']);
        $this->assertSame('Changed my mind', end($data['history'])['note'], 'the reason of a cancellation is visible');
        $this->assertSame(['payable_total' => 0, 'remaining_amount' => 0], array_intersect_key($data['payment'], array_flip(['payable_total', 'remaining_amount'])));
        $this->assertSame($customer->id, AuditLog::where('action', AuditAction::ORDER_STATUS_CHANGED->value)->latest('id')->first()->actor_id);
    }

    public function test_the_customer_cannot_cancel_once_the_factory_has_the_carpets(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $this->app->make(OrderWorkflow::class)->accept($order, $order->factory->owner);
        $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}"));
        $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $order->factory->owner, OrderStatus::RECEIVED);

        $this->assertApiError($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'Too late?']), 422);
        $this->assertSame(OrderStatus::RECEIVED, $order->fresh()->status);
    }

    public function test_confirming_the_final_price_unlocks_washing(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $this->assertApiError($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/confirm-final"), 422);

        $order = $this->priced($order);
        $view = $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}"))['order'];
        $this->assertTrue($view['awaiting_final_confirmation']);
        $this->assertSame([108_200, 115_040, 6_840], [$view['estimated']['total'], $view['final']['total'], $view['difference']]);

        // Staff cannot start washing before the customer confirms.
        $this->expectsWashingRefused($order);

        $data = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/confirm-final"))['order'];
        $this->assertNotNull($data['final_confirmed_at']);
        $this->assertFalse($data['awaiting_final_confirmation']);
        $this->assertSame('final_price_confirmed', end($data['history'])['event']);
        $this->assertApiError($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/confirm-final"), 422);

        $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $order->factory->owner, OrderStatus::WASHING);
        $this->assertSame(OrderStatus::WASHING, $order->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', AuditAction::ORDER_FINAL_CONFIRMED->value)->count());
    }

    private function expectsWashingRefused(Order $order): void
    {
        try {
            $this->app->make(OrderWorkflow::class)->advance($order->fresh(), $order->factory->owner, OrderStatus::WASHING);
            $this->fail('Washing started without confirmation.');
        } catch (DomainRuleViolation) {
            $this->assertSame(OrderStatus::MEASURING, $order->fresh()->status);
        }
    }

    public function test_declining_the_final_price_cancels_and_turns_a_prepayment_into_credit(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        (new RecordPayment)->handle($order, 50_000, PaymentMethod::CARD, $order->factory->owner);
        $order = $this->priced($order);

        $data = $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'Too expensive']))['order'];

        $this->assertSame('cancelled', $data['status']);
        $this->assertSame('final_price_declined', end($data['history'])['event']);
        $this->assertSame(['payable_total' => 0, 'paid_amount' => 50_000, 'remaining_amount' => 0, 'credit_amount' => 50_000, 'state' => 'overpaid'], $data['payment']);
        $this->assertSame(1, $order->payments()->count(), 'no payment is deleted');
    }

    public function test_after_confirmation_the_customer_can_no_longer_cancel(): void
    {
        ['order' => $order, 'customer' => $customer] = $this->appOrder();
        $order = $this->priced($order);
        $this->app->make(OrderWorkflow::class)->confirmFinalPrice($order, $customer);

        $this->assertApiError($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$order->id}/cancel", ['reason' => 'Second thoughts']), 422);
    }

    public function test_staff_and_admins_cannot_use_the_customer_order_surface(): void
    {
        ['order' => $order, 'catalog' => $c] = $this->appOrder();

        foreach ([$c['factory']->owner, User::factory()->superAdmin()->create()] as $user) {
            $this->assertApiError($this->signedInAs($user)->getJson("/api/v1/customer/orders/{$order->id}"), 403);
            $this->assertApiError($this->signedInAs($user)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders", ['items' => $this->referenceItems($c)]), 403);
        }
        $this->assertApiError($this->anonymous()->getJson("/api/v1/customer/orders/{$order->id}"), 401);
    }
}
