<?php

namespace Tests\Feature\FactoryManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

class CustomerManagementTest extends TestCase
{
    use ActsInOrganization, BuildsPricedOrders, RefreshDatabase;

    public function test_owner_creates_a_walk_in_customer(): void
    {
        $factory = Factory::factory()->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', [
            'name' => 'Nodira', 'phone' => '+998 90 123 45 67', 'notes' => 'Calls after 6pm',
        ]), 201);

        $this->assertSame('+998901234567', $data['customer']['phone']);
        $this->assertFalse($data['customer']['is_registered']);
        $this->assertSame(0, $data['customer']['orders_count']);
        $this->assertSame(0, $data['customer']['outstanding']);

        $record = FactoryCustomer::withoutGlobalScopes()->findOrFail($data['customer']['id']);
        $this->assertSame($factory->id, $record->factory_id);
        $this->assertNull($record->user_id);
        $this->assertSame(AuditAction::CUSTOMER_CREATED->value, AuditLog::sole()->action);
    }

    public function test_manual_creation_never_links_or_reveals_a_platform_account(): void
    {
        $factory = Factory::factory()->create();
        $appUser = User::factory()->customer()->create(['phone' => '+998901234567', 'phone_verified_at' => now()]);

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', [
            'name' => 'Someone', 'phone' => '+998901234567',
        ]), 201);

        $this->assertFalse($data['customer']['is_registered']);
        $this->assertNull(FactoryCustomer::withoutGlobalScopes()->find($data['customer']['id'])->user_id);
        $this->assertArrayNotHasKey('user_id', $data['customer']);
        $this->assertNotSame($appUser->name, $data['customer']['name']);
    }

    public function test_phone_is_unique_among_the_factorys_manual_records_only(): void
    {
        $factory = Factory::factory()->create();
        FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998901234567']);
        FactoryCustomerFactory::new()->for(Factory::factory()->create())->create(['phone' => '+998907777777']);

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', ['name' => 'Dup', 'phone' => '+998 90 123-45-67']), 422)
            ->assertJsonValidationErrors(['phone'], 'errors');

        // The same phone at another factory is that factory's business.
        $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', ['name' => 'Other', 'phone' => '+998907777777']), 201);
    }

    public function test_customer_fields_the_client_cannot_set(): void
    {
        $factory = Factory::factory()->create();
        $user = User::factory()->customer()->create();

        $this->assertApiError($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', [
            'name' => 'X Y', 'phone' => '+998901112233', 'user_id' => $user->id, 'factory_id' => 1,
        ]), 422)->assertJsonValidationErrors(['user_id', 'factory_id'], 'errors');

        $this->assertSame(0, FactoryCustomer::withoutGlobalScopes()->count());
    }

    public function test_update(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $other = FactoryCustomerFactory::new()->for($factory)->create();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson("/api/v1/organization/customers/{$customer->id}", ['name' => 'Renamed', 'notes' => null]));
        $this->assertSame('Renamed', $data['customer']['name']);

        $this->assertApiSuccess($this->asOwnerOf($factory)->patchJson("/api/v1/organization/customers/{$customer->id}", ['phone' => $customer->phone]));
        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/customers/{$customer->id}", ['phone' => $other->phone]), 422);
        $this->assertApiError($this->asOwnerOf($factory)->patchJson("/api/v1/organization/customers/{$customer->id}", ['user_id' => 1]), 422);

        $this->assertSame(AuditAction::CUSTOMER_UPDATED->value, AuditLog::sole()->action);
    }

    public function test_list_with_spending_and_outstanding(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $payer = FactoryCustomerFactory::new()->for($factory)->create(['name' => 'Payer Person']);
        $debtor = FactoryCustomerFactory::new()->forUser(User::factory()->customer()->create())->for($factory)->create();
        $idle = FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998935550000']);

        $paid = $this->pricedOrder($catalog, $payer);                 // 189,980
        (new RecordPayment)->handle($paid, 189_980, PaymentMethod::CASH, $factory->owner);
        $open = $this->pricedOrder($catalog, $debtor);                // 189,980
        (new RecordPayment)->handle($open, 80_000, PaymentMethod::CARD, $factory->owner);
        $cancelled = $this->newOrder($factory, $debtor);              // not counted
        (new ChangeOrderStatus)->handle($cancelled, OrderStatus::CANCELLED, note: 'Test reason');

        $items = collect($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/customers'))['items'])->keyBy('id');

        $this->assertSame(['orders_count' => 1, 'total_billed' => 189_980, 'total_paid' => 189_980, 'outstanding' => 0],
            $items[$payer->id] ? array_intersect_key($items[$payer->id], array_flip(['orders_count', 'total_billed', 'total_paid', 'outstanding'])) : []);
        $this->assertSame(1, $items[$debtor->id]['orders_count']);
        $this->assertSame(80_000, $items[$debtor->id]['total_paid']);
        $this->assertSame(109_980, $items[$debtor->id]['outstanding']);
        $this->assertTrue($items[$debtor->id]['is_registered']);
        $this->assertSame(0, $items[$idle->id]['orders_count']);
        $this->assertNull($items[$idle->id]['last_order_at']);

        $filter = fn (string $q) => array_column($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/customers'.$q))['items'], 'id');
        $this->assertSame([$debtor->id], $filter('?status=with_balance'));
        $this->assertSame([$debtor->id], $filter('?status=registered'));
        $this->assertEqualsCanonicalizing([$payer->id, $idle->id], $filter('?status=walk_in'));
        $this->assertSame([$payer->id], $filter('?search=payer'));
        $this->assertSame([$idle->id], $filter('?search=93%20555'));
    }

    public function test_order_and_payment_history(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $order = $this->pricedOrder($catalog, $customer);
        (new RecordPayment)->handle($order, 50_000, PaymentMethod::CASH, $factory->owner, reference: 'R-1');
        $this->pricedOrder($catalog); // someone else's order

        $orders = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/orders"))['items'];
        $this->assertSame([$order->order_number], array_column($orders, 'order_number'));
        $this->assertSame(189_980, $orders[0]['final_total']);
        $this->assertSame(139_980, $orders[0]['remaining_amount']);

        $payments = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/payments"))['items'];
        $this->assertCount(1, $payments);
        $this->assertSame(50_000, $payments[0]['amount']);
        $this->assertSame($order->order_number, $payments[0]['order_number']);
        $this->assertSame('payment', $payments[0]['type']);
    }

    public function test_history_needs_order_and_payment_permissions(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW])->getJson("/api/v1/organization/customers/{$customer->id}/orders"), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW, Permission::ORDERS_VIEW])->getJson("/api/v1/organization/customers/{$customer->id}/orders"));
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW, Permission::ORDERS_VIEW])->getJson("/api/v1/organization/customers/{$customer->id}/payments"), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW, Permission::PAYMENTS_VIEW])->getJson("/api/v1/organization/customers/{$customer->id}/payments"));
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW])->postJson('/api/v1/organization/customers', ['name' => 'A B', 'phone' => '+998901112233']), 403);
        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_CREATE])->patchJson("/api/v1/organization/customers/{$customer->id}", ['name' => 'Z']), 403);
    }

    public function test_another_factorys_customer_is_not_found(): void
    {
        $factory = Factory::factory()->create();
        $foreign = FactoryCustomerFactory::new()->for(Factory::factory()->create())->create(['name' => 'Foreign']);
        $owner = $this->asOwnerOf($factory);

        $this->assertApiError($owner->getJson("/api/v1/organization/customers/{$foreign->id}"), 404);
        $this->assertApiError($owner->patchJson("/api/v1/organization/customers/{$foreign->id}", ['name' => 'Hijack']), 404);
        $this->assertApiError($owner->getJson("/api/v1/organization/customers/{$foreign->id}/orders"), 404);
        $this->assertApiError($owner->getJson("/api/v1/organization/customers/{$foreign->id}/payments"), 404);
        $this->assertSame('Foreign', FactoryCustomer::withoutGlobalScopes()->find($foreign->id)->name);
    }

    public function test_platform_customer_record_links_walk_in_only_with_a_verified_phone(): void
    {
        $factory = Factory::factory()->create();
        $walkIn = FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998901234567']);
        $unverified = User::factory()->customer()->create(['phone' => '+998901234567', 'phone_verified_at' => null]);
        $action = $this->app->make(ManageFactoryCustomer::class);

        $record = $action->forPlatformCustomer($factory->id, $unverified);
        $this->assertNotSame($walkIn->id, $record->id);
        $this->assertNull($walkIn->fresh()->user_id);
        $this->assertSame($unverified->id, $record->user_id);
        $this->assertSame($record->id, $action->forPlatformCustomer($factory->id, $unverified)->id, 'idempotent');

        $unverified->forceFill(['phone' => '+998909999999'])->save();
        $walkIn2 = FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998905550011']);
        $verified = User::factory()->customer()->create(['phone' => '+998905550011', 'phone_verified_at' => now()]);

        $linked = $action->forPlatformCustomer($factory->id, $verified);
        $this->assertSame($walkIn2->id, $linked->id);
        $this->assertSame($verified->id, $walkIn2->fresh()->user_id);
    }
}
