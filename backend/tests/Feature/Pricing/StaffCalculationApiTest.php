<?php

namespace Tests\Feature\Pricing;

use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsPricingScenarios;
use Tests\TestCase;

class StaffCalculationApiTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsPricingScenarios, RefreshDatabase;

    public function test_staff_preview_with_discount(): void
    {
        $c = $this->factoryWithCatalog();
        $items = [
            ['service_id' => $c['wash']->id, 'length' => '10', 'width' => '10'],  // 1,200,000
            ['service_id' => $c['disinfection']->id],
            ['service_id' => $c['delivery']->id],
        ];

        $calc = $this->assertApiSuccess($this->asEmployeeOf($c['factory'], [Permission::PRICING_VIEW])->postJson('/api/v1/organization/pricing/preview', [
            'items' => $items, 'discount_type' => 'percent', 'discount_value' => 1_000,
        ]))['calculation'];
        $this->assertSame([122_000, 1_220_000 - 122_000 + 15_000], [$calc['discount'], $calc['total']]);

        $exact = $this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', ['items' => $items, 'discount_type' => 'fixed', 'discount_value' => 1_220_000]);
        $this->assertSame(15_000, $this->assertApiSuccess($exact)['calculation']['total']);
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', ['items' => $items, 'discount_type' => 'fixed', 'discount_value' => 1_220_001]), 422);
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', ['items' => $items, 'discount_type' => 'percent', 'discount_value' => 10_001]), 422);
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', ['items' => $items, 'discount_value' => 5]), 422);
    }

    public function test_staff_preview_permissions_and_tenancy(): void
    {
        $c = $this->factoryWithCatalog();
        $foreign = $this->factoryWithCatalog();
        $body = ['items' => [['service_id' => $c['wash']->id, 'length' => '1', 'width' => '1']]];

        $this->assertApiError($this->asEmployeeOf($c['factory'], [Permission::SERVICES_VIEW])->postJson('/api/v1/organization/pricing/preview', $body), 403);
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview',
            ['items' => [['service_id' => $foreign['wash']->id, 'length' => '1', 'width' => '1']]]), 422);
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', [...$body, 'factory_id' => $foreign['factory']->id]), 422);

        $c['factory']->forceFill(['status' => 'suspended'])->save();
        $this->assertApiError($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/pricing/preview', $body), 403);
    }

    public function test_order_calculation_view_and_final_preview(): void
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder();
        $factory = $order->factory;
        $api = $this->asEmployeeOf($factory, [Permission::ORDERS_VIEW]);

        $view = $this->assertApiSuccess($api->getJson("/api/v1/organization/orders/{$order->id}/calculation"))['calculation'];
        $this->assertSame(123_200, $view['estimate']['total']);
        $this->assertNull($view['final']);
        $this->assertNull($view['difference']);
        $this->assertSame(['payable_total' => 123_200, 'payable_basis' => 'estimate', 'paid_amount' => 0, 'remaining_amount' => 123_200, 'credit_amount' => 0, 'state' => 'unpaid'], $view['payment']);

        $before = DB::table('order_items')->orderBy('id')->get();
        $preview = $this->assertApiSuccess($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", [
            'items' => [['order_item_id' => $carpet->id, 'length' => '3.60', 'width' => '2.20']],
        ]))['calculation'];
        $this->assertTrue($preview['final_is_preview']);
        $this->assertSame(130_040, $preview['final']['total']);
        $this->assertSame(6_840, $preview['difference']['total']);
        $this->assertSame(['given', 'fixed', 'fixed'], array_column($preview['final']['lines'], 'measurement_source'));
        $this->assertEquals($before, DB::table('order_items')->orderBy('id')->get(), 'a preview stores nothing');
        $this->assertNull($order->fresh()->final_total);

        // Without measurements the preview falls back to the estimate.
        $fallback = $this->assertApiSuccess($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", ['items' => []]))['calculation'];
        $this->assertSame([123_200, 0], [$fallback['final']['total'], $fallback['difference']['total']]);
        $this->assertSame('estimate', $fallback['final']['lines'][0]['measurement_source']);

        $this->assertApiError($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", ['items' => [['order_item_id' => 999_999, 'quantity' => '1']]]), 422);
        $this->assertApiError($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", ['items' => [['order_item_id' => $carpet->id, 'length' => '0', 'width' => '2']]]), 422);
        $this->assertApiError($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", ['items' => [['order_item_id' => $carpet->id, 'length' => '3', 'width' => '2', 'unit_price' => 1]]]), 422);

        // After final pricing the stored final is shown and previews are refused.
        $this->measure($carpet, '3.60', '2.20');
        (new FinalizeOrderPricing)->handle($order->fresh(), $factory->owner);
        $stored = $this->assertApiSuccess($api->getJson("/api/v1/organization/orders/{$order->id}/calculation"))['calculation'];
        $this->assertFalse($stored['final_is_preview']);
        $this->assertSame(130_040, $stored['final']['total']);
        $this->assertSame('final', $stored['payment']['payable_basis']);
        $this->assertApiError($api->postJson("/api/v1/organization/orders/{$order->id}/calculation/preview", ['items' => []]), 422);
    }

    public function test_order_calculation_authorization_and_tenancy(): void
    {
        ['order' => $order] = $this->estimatedOrder();
        ['order' => $foreign] = $this->estimatedOrder();

        $this->assertApiError($this->asEmployeeOf($order->factory, [Permission::PRICING_VIEW])->getJson("/api/v1/organization/orders/{$order->id}/calculation"), 403);
        $this->assertApiError($this->asOwnerOf($order->factory)->getJson("/api/v1/organization/orders/{$foreign->id}/calculation"), 404);
        $this->assertApiError($this->asOwnerOf($order->factory)->postJson("/api/v1/organization/orders/{$foreign->id}/calculation/preview", ['items' => []]), 404);
        $this->assertApiError($this->anonymous()->getJson("/api/v1/organization/orders/{$order->id}/calculation"), 401);
    }

    public function test_the_customer_sees_estimate_final_and_credit_of_their_own_order(): void
    {
        $customer = $this->customer();
        $catalog = $this->factoryWithCatalog();
        $record = $this->app->make(ManageFactoryCustomer::class)->forPlatformCustomer($catalog['factory']->id, $customer);
        $order = $this->newOrder($catalog['factory'], $record, delivery: true);
        $carpet = (new AddOrderItem)->handle($order, $catalog['wash'], length: '3.50', width: '2.10');
        (new AddOrderItem)->handle($order, $catalog['disinfection'], parent: $carpet);
        (new AddOrderItem)->handle($order, $catalog['delivery']);
        (new RecordPayment)->handle($order->fresh(), 123_200, PaymentMethod::CARD, $catalog['factory']->owner);
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order->fresh(), $status);
        }
        $this->measure($carpet, '3.00', '2.00'); // 72,000 + 35,000 = 107,000
        (new FinalizeOrderPricing)->handle($order->fresh(), $catalog['factory']->owner);

        $view = $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$order->id}/calculation"))['calculation'];

        $this->assertSame([123_200, 107_000, -16_200], [$view['estimate']['total'], $view['final']['total'], $view['difference']['total']]);
        $this->assertSame(['remaining_amount' => 0, 'credit_amount' => 16_200, 'state' => 'overpaid'],
            array_intersect_key($view['payment'], array_flip(['remaining_amount', 'credit_amount', 'state'])));
        $this->assertStringNotContainsString('internal_note', json_encode($view));

        $this->assertApiError($this->asOwnerOf($catalog['factory'])->getJson("/api/v1/customer/orders/{$order->id}/calculation"), 403);
    }
}
