<?php

namespace Tests\Feature\CustomerManagement;

use App\Domain\Customers\ManageFactoryCustomer;
use App\Models\Factory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

class CustomerOrderHistoryTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsPricedOrders, RefreshDatabase;

    public function test_customer_sees_own_orders_across_factories_and_nothing_else(): void
    {
        $alice = $this->customer();
        $bob = $this->customer();
        $catalogA = $this->factoryWithCatalog();
        $catalogB = $this->factoryWithCatalog();
        $links = $this->app->make(ManageFactoryCustomer::class);

        $a1 = $this->pricedOrder($catalogA, $links->forPlatformCustomer($catalogA['factory']->id, $alice));
        $a1->forceFill(['internal_note' => 'Difficult stain — charge extra', 'customer_note' => 'Please call first'])->save();
        $a2 = $this->newOrder($catalogB['factory'], $links->forPlatformCustomer($catalogB['factory']->id, $alice));
        $this->newOrder($catalogA['factory'], $links->forPlatformCustomer($catalogA['factory']->id, $bob));
        $this->newOrder($catalogA['factory']); // walk-in with nothing to do with Alice

        $response = $this->signedInAs($alice)->getJson('/api/v1/customer/orders');
        $items = $this->assertApiSuccess($response)['items'];

        $this->assertSame([$a2->id, $a1->id], array_column($items, 'id'));
        $response->assertJsonPath('meta.pagination.total', 2);
        $first = collect($items)->firstWhere('id', $a1->id);
        $this->assertSame($catalogA['factory']->display_name, $first['factory']['display_name']);
        $this->assertSame(189_980, $first['final_total']);
        $this->assertSame('Please call first', $first['customer_note']);
        $this->assertArrayNotHasKey('internal_note', $first);
        $this->assertArrayNotHasKey('factory_customer_id', $first);
        $this->assertStringNotContainsString('charge extra', $response->getContent());
    }

    public function test_an_unlinked_walk_in_with_the_same_phone_is_not_the_customers_history(): void
    {
        $factory = Factory::factory()->create();
        $alice = $this->customer(['phone' => '+998901112233']); // phone not verified
        $walkIn = FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998901112233']);
        $walkInOrder = $this->newOrder($factory, $walkIn);

        // Alice orders at the same factory through the app: she gets her own record.
        $record = $this->app->make(ManageFactoryCustomer::class)->forPlatformCustomer($factory->id, $alice);
        $ownOrder = $this->newOrder($factory, $record);

        $this->assertNotSame($walkIn->id, $record->id);
        $this->assertNull($walkIn->fresh()->user_id);
        $this->assertSame([$ownOrder->id], array_column($this->assertApiSuccess($this->signedInAs($alice)->getJson('/api/v1/customer/orders'))['items'], 'id'));
        $this->assertNotContains($walkInOrder->id, [$ownOrder->id]);
    }

    public function test_history_survives_when_the_factory_blocks_the_customer(): void
    {
        $alice = $this->customer();
        $factory = Factory::factory()->create();
        $links = $this->app->make(ManageFactoryCustomer::class);
        $record = $links->forPlatformCustomer($factory->id, $alice);
        $order = $this->newOrder($factory, $record);
        $links->block($factory->owner, $record, 'Test');

        $this->assertSame([$order->id], array_column($this->assertApiSuccess($this->signedInAs($alice)->getJson('/api/v1/customer/orders'))['items'], 'id'));
    }

    public function test_staff_cannot_read_customer_history_endpoints(): void
    {
        $factory = Factory::factory()->create();

        $this->assertApiError($this->asOwnerOf($factory)->getJson('/api/v1/customer/orders'), 403);
        $this->assertApiError($this->anonymous()->getJson('/api/v1/customer/orders'), 401);
    }
}
