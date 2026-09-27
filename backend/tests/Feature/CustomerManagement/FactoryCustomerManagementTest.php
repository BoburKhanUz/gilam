<?php

namespace Tests\Feature\CustomerManagement;

use App\Domain\Audit\AuditAction;
use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\CreateOrder;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\Permission;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

class FactoryCustomerManagementTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsPricedOrders, RefreshDatabase;

    public function test_walk_in_with_contact_and_address_details(): void
    {
        $factory = Factory::factory()->create();
        $users = User::count();

        $data = $this->assertApiSuccess($this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', [
            'name' => 'Gulnora', 'phone' => '+998 93 111 22 33', 'email' => 'Gul@Example.com',
            'address_line' => 'Sergeli 5, 12', 'latitude' => 41.22, 'longitude' => 69.21, 'notes' => 'Pays cash',
        ]), 201)['customer'];

        $this->assertSame('gul@example.com', $data['email']);
        $this->assertSame('Sergeli 5, 12', $data['address_line']);
        $this->assertSame(41.22, $data['latitude']);
        $this->assertSame('walk_in', $data['type']);
        $this->assertSame('manual', $data['source']);
        $this->assertSame('active', $data['status']);
        $this->assertNull($data['blocked_at']);
        $this->assertSame($users, User::count(), 'a walk-in never becomes a platform user');
    }

    public function test_an_authorized_employee_creates_and_an_unauthorized_one_cannot(): void
    {
        $factory = Factory::factory()->create();
        $payload = ['name' => 'Walk In', 'phone' => '+998931112233'];

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW])->postJson('/api/v1/organization/customers', $payload), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::CUSTOMERS_CREATE])->postJson('/api/v1/organization/customers', $payload), 201);
        $this->assertSame(1, FactoryCustomer::withoutGlobalScopes()->count());
    }

    public function test_a_matching_phone_never_merges_or_reveals_an_account(): void
    {
        $factory = Factory::factory()->create();
        $registered = $this->customer(['phone' => '+998931112233', 'phone_verified_at' => now()]);
        $owner = $this->asOwnerOf($factory);

        $withAccount = $owner->postJson('/api/v1/organization/customers', ['name' => 'Someone', 'phone' => '+998931112233']);
        $withoutAccount = $owner->postJson('/api/v1/organization/customers', ['name' => 'Someone', 'phone' => '+998931119999']);

        $this->assertSame(201, $withAccount->status());
        $this->assertSame(201, $withoutAccount->status());
        $strip = fn (array $c) => array_diff_key($c, array_flip(['id', 'phone', 'created_at', 'updated_at']));
        $this->assertSame($strip($withAccount->json('data.customer')), $strip($withoutAccount->json('data.customer')), 'responses are indistinguishable');
        $this->assertNull(FactoryCustomer::withoutGlobalScopes()->find($withAccount->json('data.customer.id'))->user_id);
        $this->assertSame([], Order::withoutGlobalScopes()->forCustomer($registered)->pluck('id')->all());
    }

    public function test_linking_is_audited_and_marks_the_source(): void
    {
        $factory = Factory::factory()->create();
        $walkIn = FactoryCustomerFactory::new()->for($factory)->create(['phone' => '+998905550011']);
        $verified = $this->customer(['phone' => '+998905550011', 'phone_verified_at' => now()]);
        $unverified = $this->customer(['phone' => '+998905550022']);
        $action = $this->app->make(ManageFactoryCustomer::class);

        $linked = $action->forPlatformCustomer($factory->id, $verified);
        $this->assertSame($walkIn->id, $linked->id);
        $this->assertSame('manual', $linked->source->value, 'a claimed walk-in keeps its origin');
        $this->assertSame('registered', $linked->type()->value);

        $created = $action->forPlatformCustomer($factory->id, $unverified);
        $this->assertSame('app', $created->source->value);

        $logs = AuditLog::where('factory_id', $factory->id)->orderBy('id')->get();
        $this->assertSame([AuditAction::CUSTOMER_ACCOUNT_LINKED->value, AuditAction::CUSTOMER_CREATED->value], $logs->pluck('action')->all());
        $this->assertSame('verified_phone', $logs[0]->metadata['evidence']);
        $this->assertSame($verified->id, $logs[0]->actor_id);
    }

    public function test_search_by_name_phone_and_email_with_filters(): void
    {
        $factory = Factory::factory()->create();
        $a = FactoryCustomerFactory::new()->for($factory)->create(['name' => 'Aziza Rahimova', 'phone' => '+998901110001']);
        $b = FactoryCustomerFactory::new()->for($factory)->create(['name' => 'Bekzod', 'phone' => '+998935550002', 'email' => 'bek@corp.uz']);
        $c = FactoryCustomerFactory::new()->for($factory)->forUser($this->customer())->create(['name' => 'Cyrus App']);
        $c->forceFill(['status' => 'blocked', 'blocked_at' => now()])->save();
        FactoryCustomerFactory::new()->for(Factory::factory()->create())->create(['name' => 'Aziza Other Factory']);

        $ids = fn (string $q) => array_column($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/customers'.$q))['items'], 'id');

        $this->assertSame([$a->id], $ids('?search=aziza'));
        $this->assertSame([$b->id], $ids('?search=corp.uz'));
        $this->assertSame([$b->id], $ids('?search=93%20555'));
        $this->assertSame([$c->id], $ids('?type=registered'));
        $this->assertSame([$b->id, $a->id], $ids('?type=walk_in'));
        $this->assertSame([$c->id], $ids('?status=blocked'));
        $this->assertSame([$b->id, $a->id], $ids('?status=active'));
        $this->assertSame([$c->id], $ids('?status=registered'), 'Phase 4 alias');
        $this->assertSame([], $ids('?balance=outstanding'));
        $this->assertSame([], $ids('?search=%25'));
        $this->assertApiError($this->asOwnerOf($factory)->getJson('/api/v1/organization/customers?type=vip'), 422);
    }

    public function test_the_search_predicate_can_use_the_trigram_index(): void
    {
        // On a tiny table the planner rightly prefers the tenant index; with
        // sequential scans disabled it shows the substring match itself is indexable.
        DB::statement('SET enable_seqscan = off');
        $plan = collect(DB::select("EXPLAIN SELECT id FROM factory_customers WHERE name ILIKE '%aziz%' OR email ILIKE '%aziz%' OR phone LIKE '%90111%'"))
            ->pluck('QUERY PLAN')->implode("\n");
        DB::statement('SET enable_seqscan = on');

        $this->assertStringContainsString('factory_customers_search_trgm', $plan);
    }

    public function test_block_and_unblock(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $owner = $this->asOwnerOf($factory);

        $this->assertApiError($owner->postJson("/api/v1/organization/customers/{$customer->id}/block"), 422)->assertJsonValidationErrors(['reason'], 'errors');

        $data = $this->assertApiSuccess($owner->postJson("/api/v1/organization/customers/{$customer->id}/block", ['reason' => 'Unpaid twice']))['customer'];
        $this->assertSame('blocked', $data['status']);
        $this->assertSame('Unpaid twice', $data['blocked_reason']);
        $this->assertNotNull($data['blocked_at']);
        $this->assertApiError($owner->postJson("/api/v1/organization/customers/{$customer->id}/block", ['reason' => 'again']), 422);

        $data = $this->assertApiSuccess($owner->postJson("/api/v1/organization/customers/{$customer->id}/unblock"))['customer'];
        $this->assertSame('active', $data['status']);
        $this->assertNull($data['blocked_reason']);
        $this->assertApiError($owner->postJson("/api/v1/organization/customers/{$customer->id}/unblock"), 422);

        $logs = AuditLog::orderBy('id')->get();
        $this->assertSame([AuditAction::CUSTOMER_BLOCKED->value, AuditAction::CUSTOMER_UNBLOCKED->value], $logs->pluck('action')->all());
        $this->assertSame('Unpaid twice', $logs[0]->metadata['reason']);

        $this->assertApiError($this->asEmployeeOf($factory, [Permission::CUSTOMERS_VIEW])->postJson("/api/v1/organization/customers/{$customer->id}/block", ['reason' => 'nope']), 403);
        $this->assertApiSuccess($this->asEmployeeOf($factory, [Permission::CUSTOMERS_UPDATE])->postJson("/api/v1/organization/customers/{$customer->id}/block", ['reason' => 'ok by staff']));
    }

    public function test_a_blocked_customer_cannot_get_new_orders_but_keeps_history(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $order = $this->pricedOrder($catalog, $customer);
        (new RecordPayment)->handle($order, 50_000, PaymentMethod::CASH, $factory->owner);

        $this->app->make(ManageFactoryCustomer::class)->block($factory->owner, $customer, 'Test');

        try {
            (new CreateOrder)->handle($customer->fresh(), OrderSource::MANUAL, $factory->owner);
            $this->fail('A blocked customer got a new order.');
        } catch (DomainRuleViolation) {
        }

        $stats = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/statistics"))['statistics'];
        $this->assertSame(1, $stats['orders']['total']);
        $this->assertSame(50_000, $stats['total_paid']);
        $this->assertCount(1, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/orders"))['items']);
        $this->assertCount(1, $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/payments"))['items']);
        $this->assertSame(1, Payment::withoutGlobalScopes()->count());
    }

    public function test_statistics_are_derived_from_orders(): void
    {
        $catalog = $this->factoryWithCatalog();
        $factory = $catalog['factory'];
        $customer = FactoryCustomerFactory::new()->for($factory)->create();

        $done = $this->pricedOrder($catalog, $customer, complete: true);      // 189,980
        (new RecordPayment)->handle($done, 189_980, PaymentMethod::CASH, $factory->owner);
        $open = $this->pricedOrder($catalog, $customer);                      // 189,980, measuring
        (new RecordPayment)->handle($open, 40_000, PaymentMethod::CARD, $factory->owner);
        $cancelled = $this->newOrder($factory, $customer);
        (new AddOrderItem)->handle($cancelled, $catalog['wash'], length: '3', width: '4'); // 144,000 estimate — must not count
        (new ChangeOrderStatus)->handle($cancelled, OrderStatus::CANCELLED, note: 'Test reason');
        (new ChangeOrderStatus)->handle($this->newOrder($factory, $customer), OrderStatus::REJECTED, note: 'Test reason');
        $this->pricedOrder($catalog, complete: true); // another customer

        $s = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/statistics"))['statistics'];

        $this->assertSame(4, $s['orders']['total']);
        $this->assertSame(1, $s['orders']['open']);
        $this->assertSame(1, $s['orders']['completed']);
        $this->assertSame(1, $s['orders']['cancelled']);
        $this->assertSame(1, $s['orders']['rejected']);
        $this->assertSame(1, $s['orders']['by_status']['measuring']);
        $this->assertSame(0, $s['orders']['by_status']['pending']);
        $this->assertCount(12, $s['orders']['by_status']);
        $this->assertSame(379_960, $s['total_billed']);
        $this->assertSame(229_980, $s['total_paid']);
        $this->assertSame(149_980, $s['outstanding']);
        $this->assertSame(189_980, $s['average_completed_order_value']);
        $this->assertNotNull($s['first_order_at']);

        // The list aggregates agree with the statistics.
        $item = collect($this->assertApiSuccess($this->asOwnerOf($factory)->getJson('/api/v1/organization/customers'))['items'])->firstWhere('id', $customer->id);
        $this->assertSame([2, 379_960, 229_980, 149_980], [$item['orders_count'], $item['total_billed'], $item['total_paid'], $item['outstanding']]);
    }

    public function test_statistics_without_orders_are_zero_and_null(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();

        $s = $this->assertApiSuccess($this->asOwnerOf($factory)->getJson("/api/v1/organization/customers/{$customer->id}/statistics"))['statistics'];

        $this->assertSame(0, $s['orders']['total']);
        $this->assertSame([0, 0, 0], [$s['total_billed'], $s['total_paid'], $s['outstanding']]);
        $this->assertNull($s['average_completed_order_value']);
        $this->assertNull($s['first_order_at']);
        $this->assertNull($s['last_order_at']);
        $this->assertSame(array_fill_keys(array_map(fn ($s) => $s->value, OrderStatus::cases()), 0), $s['orders']['by_status']);
    }

    public function test_financial_status_and_link_fields_cannot_be_written(): void
    {
        $factory = Factory::factory()->create();
        $customer = FactoryCustomerFactory::new()->for($factory)->create();
        $user = $this->customer();
        $owner = $this->asOwnerOf($factory);

        $forbidden = ['total_paid' => 0, 'outstanding' => 0, 'total_billed' => 5, 'orders_count' => 9, 'balance' => 0,
            'status' => 'blocked', 'source' => 'app', 'type' => 'registered', 'user_id' => $user->id, 'customer_profile_id' => 1, 'blocked_at' => now()->toIso8601String()];

        $this->assertApiError($owner->patchJson("/api/v1/organization/customers/{$customer->id}", $forbidden), 422)
            ->assertJsonValidationErrors(array_keys($forbidden), 'errors');
        $this->assertApiError($owner->postJson('/api/v1/organization/customers', ['name' => 'X Y', 'phone' => '+998901231231', ...$forbidden]), 422);

        $fresh = FactoryCustomer::withoutGlobalScopes()->find($customer->id);
        $this->assertNull($fresh->user_id);
        $this->assertSame('active', $fresh->status->value);
        $this->assertSame('manual', $fresh->source->value);
    }

    public function test_statistics_block_and_unblock_are_tenant_scoped(): void
    {
        $factory = Factory::factory()->create();
        $foreign = FactoryCustomerFactory::new()->for(Factory::factory()->create())->create();
        $owner = $this->asOwnerOf($factory);

        $this->assertApiError($owner->getJson("/api/v1/organization/customers/{$foreign->id}/statistics"), 404);
        $this->assertApiError($owner->postJson("/api/v1/organization/customers/{$foreign->id}/block", ['reason' => 'cross tenant']), 404);
        $this->assertApiError($owner->postJson("/api/v1/organization/customers/{$foreign->id}/unblock"), 404);
        $this->assertSame('active', FactoryCustomer::withoutGlobalScopes()->find($foreign->id)->status->value);
    }

    public function test_customer_list_query_count_does_not_grow_with_rows(): void
    {
        $factory = Factory::factory()->create();
        FactoryCustomerFactory::new()->for($factory)->count(2)->create();

        $count = function () use ($factory): int {
            $api = $this->asOwnerOf($factory); // token issued before counting
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($api->getJson('/api/v1/organization/customers'));
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $few = $count();
        FactoryCustomerFactory::new()->for($factory)->count(18)->create();

        $this->assertSame($few, $count());
    }
}
