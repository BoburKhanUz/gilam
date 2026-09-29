<?php

namespace Tests\Feature\Subscriptions;

use App\Enums\OrderStatus;
use App\Models\Factory;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** Decision D10: a read-only factory takes no new app orders; customers keep their existing ones. */
class ReadOnlyFactoryCustomerTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, BuildsSubscriptions, RefreshDatabase;

    public function test_a_read_only_factory_accepts_no_new_app_orders_but_existing_ones_stay_usable(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customer = $this->customer();
        $orderUrl = "/api/v1/customer/factories/{$factory->id}/orders";
        $existing = $this->assertApiSuccess($this->signedInAs($customer)->postJson($orderUrl, ['items' => $this->referenceItems($catalog)]), 201)['order']['id'];

        $this->expire($factory);

        $this->assertApiError($this->signedInAs($customer)->postJson($orderUrl, ['items' => $this->referenceItems($catalog)]), 422)
            ->assertJsonPath('code', 'factory_not_accepting_orders');
        $this->assertSame(1, Order::withoutGlobalScopes()->where('factory_id', $factory->id)->count());

        // The directory, the profile and the estimate say so; the factory stays listed.
        $this->anonymous();
        $listed = collect($this->assertApiSuccess($this->getJson('/api/v1/factories'))['items'])->firstWhere('id', $factory->id);
        $this->assertFalse($listed['accepts_orders']);
        $this->assertFalse($this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory']['accepts_orders']);
        $estimate = $this->assertApiSuccess($this->postJson("/api/v1/factories/{$factory->id}/estimate", ['items' => $this->referenceItems($catalog)]));
        $this->assertFalse($estimate['factory']['accepts_orders']);

        // The customer still sees and can cancel the existing order.
        $this->assertApiSuccess($this->signedInAs($customer)->getJson("/api/v1/customer/orders/{$existing}"));
        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/orders/{$existing}/cancel", ['reason' => 'Changed my mind']));
        $this->assertSame(OrderStatus::CANCELLED, Order::withoutGlobalScopes()->findOrFail($existing)->status);
    }

    public function test_in_grace_and_after_renewal_orders_are_accepted(): void
    {
        $catalog = $this->factoryWithCatalog();
        $this->pastDue($catalog['factory']);
        $customer = $this->customer();

        $this->assertApiSuccess($this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$catalog['factory']->id}/orders", ['items' => $this->referenceItems($catalog)]), 201);
        $this->anonymous();
        $this->assertTrue($this->assertApiSuccess($this->getJson("/api/v1/factories/{$catalog['factory']->id}"))['factory']['accepts_orders']);
    }

    public function test_the_owner_switch_still_applies_with_a_running_subscription(): void
    {
        $factory = Factory::factory()->create(['accepts_orders' => false]);
        $this->anonymous();
        $this->assertFalse($this->assertApiSuccess($this->getJson("/api/v1/factories/{$factory->id}"))['factory']['accepts_orders']);
    }

    public function test_the_directory_reads_subscriptions_without_n_plus_one(): void
    {
        foreach (range(1, 6) as $i) {
            $f = Factory::factory()->create();
            if ($i % 2 === 0) {
                $this->expire($f);
            }
        }
        $this->anonymous();
        $count = 0;
        DB::listen(function ($q) use (&$count) {
            if (str_contains($q->sql, 'from "subscriptions"')) {
                $count++;
            }
        });

        $items = $this->assertApiSuccess($this->getJson('/api/v1/factories?per_page=50'))['items'];

        $this->assertCount(6, $items);
        $this->assertSame(3, collect($items)->where('accepts_orders', false)->count());
        $this->assertSame(1, $count);
    }
}
