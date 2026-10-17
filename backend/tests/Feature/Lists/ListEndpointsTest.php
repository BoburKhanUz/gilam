<?php

namespace Tests\Feature\Lists;

use App\Domain\Payments\RecordPayment;
use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Enums\PaymentMethod;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ExpenseFactory;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Phase 15 (QF7): every paginated list keeps the same promises — pages
 * that add up to the whole list in a deterministic order (ties broken by
 * id), exact-page-size and page-size + 1 edges, empty pages past the end,
 * empty datasets, refused malformed / out-of-range parameters, the
 * maximum page size, and nothing from another tenant. Fixtures share one
 * timestamp so tie-breaks are always exercised.
 */
class ListEndpointsTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private array $a;

    private array $b;

    private User $customerUser;

    private User $admin;

    private FactoryCustomer $regular;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-09-28 10:00:00', 'UTC'));
        $this->seedPermissions();
        $this->admin = User::factory()->superAdmin()->create();
        $this->customerUser = $this->customer();
        $this->a = $this->tenant(orders: 5);
        $this->b = $this->tenant(orders: 3);
        $this->factoryWithCatalog(); // a third public factory for the directory
        $this->regular = FactoryCustomerFactory::new()->for($this->a['factory'])->create();
        foreach (range(1, 3) as $_) {
            $this->payOnce($this->manualOrder($this->a, $this->regular));
        }
        foreach ([$this->a, $this->b] as $tenant) {
            $record = FactoryCustomerFactory::new()->for($tenant['factory'])->forUser($this->customerUser)->create();
            $this->manualOrder($tenant, $record);
            $this->manualOrder($tenant, $record);
        }
        $lifecycle = $this->app->make(SubscriptionLifecycle::class);
        foreach ([$this->a, $this->b, $this->a] as $tenant) {
            $lifecycle->recordPayment($this->admin, $tenant['factory'], ['amount' => 199_000, 'method' => 'bank_transfer']);
        }
        foreach (range(1, 3) as $i) {
            DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => 'order.accepted', 'notifiable_type' => 'user',
                'notifiable_id' => $this->customerUser->id, 'factory_id' => $this->a['factory']->id, 'source_key' => "qa:{$i}", 'data' => '{"order_id": 1}',
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function tenant(int $orders): array
    {
        $c = $this->factoryWithCatalog();
        foreach (range(1, $orders) as $_) {
            $this->payOnce($this->manualOrder($c));
        }
        foreach (range(1, 3) as $_) {
            $this->employeeOf($c['factory']);
        }
        ExpenseFactory::new()->count(4)->create(['factory_id' => $c['factory']->id, 'spent_on' => '2026-09-27']);

        return $c;
    }

    private function payOnce($order): void
    {
        $this->app->make(RecordPayment::class)->handle($order, 1_000, PaymentMethod::CASH, $order->factory->owner);
    }

    /** @return array<string, array{0: callable, 1: string, 2: ?callable}> list → [actor, uri, ids it may contain] */
    private function lists(): array
    {
        $a = $this->a['factory']->id;
        $owner = fn () => $this->asOwnerOf($this->a['factory']);
        $customer = fn () => $this->signedInAs($this->customerUser);
        $admin = fn () => $this->signedInAs($this->admin);
        $ids = fn (string $table, string $column = 'factory_id', $value = null) => fn () => DB::table($table)->where($column, $value ?? $a)->pluck('id')->map(fn ($id) => (string) $id)->all();

        return [
            'organization orders' => [$owner, '/api/v1/organization/orders', $ids('orders')],
            'organization customers' => [$owner, '/api/v1/organization/customers', $ids('factory_customers')],
            'organization employees' => [$owner, '/api/v1/organization/employees', $ids('employees')],
            'organization services' => [$owner, '/api/v1/organization/services', $ids('services')],
            'organization payments' => [$owner, '/api/v1/organization/payments', $ids('payments')],
            'organization expenses' => [$owner, '/api/v1/organization/expenses', $ids('expenses')],
            'organization activity' => [$owner, '/api/v1/organization/activity', $ids('order_status_histories')],
            'organization audit log' => [$owner, '/api/v1/organization/audit-logs', $ids('audit_logs')],
            'a customer\'s orders' => [$owner, "/api/v1/organization/customers/{$this->regular->id}/orders", $ids('orders', 'factory_customer_id', $this->regular->id)],
            'a customer\'s payments' => [$owner, "/api/v1/organization/customers/{$this->regular->id}/payments",
                fn () => DB::table('payments')->whereIn('order_id', DB::table('orders')->where('factory_customer_id', $this->regular->id)->pluck('id'))->pluck('id')->map(fn ($id) => (string) $id)->all()],
            'customer orders' => [$customer, '/api/v1/customer/orders', fn () => DB::table('orders')->whereIn('factory_customer_id',
                DB::table('factory_customers')->where('user_id', $this->customerUser->id)->pluck('id'))->pluck('id')->map(fn ($id) => (string) $id)->all()],
            'notifications' => [$customer, '/api/v1/notifications', fn () => DB::table('notifications')->where('notifiable_id', $this->customerUser->id)->pluck('id')->all()],
            'public directory' => [fn () => $this->anonymous(), '/api/v1/factories', null],
            'admin factories' => [$admin, '/api/v1/admin/factories', fn () => DB::table('factories')->pluck('id')->map(fn ($id) => (string) $id)->all()],
            'admin subscription payments' => [$admin, '/api/v1/admin/subscription-payments', fn () => DB::table('subscription_payments')->pluck('id')->map(fn ($id) => (string) $id)->all()],
            'admin audit log' => [$admin, '/api/v1/admin/audit-logs', fn () => DB::table('audit_logs')->pluck('id')->map(fn ($id) => (string) $id)->all()],
        ];
    }

    /** @return array{0: list<string>, 1: array<string, int>} ids of one page and its pagination */
    private function page(callable $as, string $uri, int $page, int $perPage): array
    {
        $response = $as()->getJson($uri.(str_contains($uri, '?') ? '&' : '?')."page={$page}&per_page={$perPage}");
        $data = $this->assertApiSuccess($response);

        return [array_map(fn ($item) => (string) $item['id'], $data['items']), $response->json('meta.pagination')];
    }

    public function test_every_list_paginates_completely_deterministically_and_within_its_tenant(): void
    {
        foreach ($this->lists() as $name => [$as, $uri, $allowed]) {
            [$all, $meta] = $this->page($as, $uri, 1, 100);
            $total = $meta['total'];
            $this->assertGreaterThanOrEqual(3, $total, "{$name}: fixture too small");
            $this->assertCount($total, $all, "{$name}: per_page=100 returns everything");
            $this->assertSame($all, array_values(array_unique($all)), "{$name}: no duplicates");
            $this->assertSame($all, $this->page($as, $uri, 1, 100)[0], "{$name}: the order is deterministic");
            if ($allowed !== null) {
                $this->assertSame([], array_values(array_diff($all, $allowed())), "{$name}: only the caller's own records");
            }

            // Page size 2: the pages add up to the whole list, in the same order.
            $pages = [];
            $last = (int) ceil($total / 2);
            for ($p = 1; $p <= $last; $p++) {
                [$ids, $m] = $this->page($as, $uri, $p, 2);
                $this->assertSame(['current_page' => $p, 'per_page' => 2, 'total' => $total, 'last_page' => $last], $m, "{$name}: page {$p} meta");
                $this->assertCount($p < $last ? 2 : $total - 2 * ($last - 1), $ids, "{$name}: page {$p} size");
                $pages = [...$pages, ...$ids];
            }
            $this->assertSame($all, $pages, "{$name}: pages concatenate to the full list");
            $this->assertSame([], $this->page($as, $uri, $last + 1, 2)[0], "{$name}: past the end is empty");

            // Exactly one page, and one page short by one.
            [$exact, $m] = $this->page($as, $uri, 1, $total);
            $this->assertSame([$all, 1], [$exact, $m['last_page']], "{$name}: per_page = total");
            $this->assertSame([], $this->page($as, $uri, 2, $total)[0]);
            [$short, $m] = $this->page($as, $uri, 2, $total - 1);
            $this->assertSame([[end($all)], 2], [$short, $m['last_page']], "{$name}: per_page = total - 1 leaves one on page 2");
        }
    }

    public function test_every_list_refuses_malformed_or_out_of_range_paging(): void
    {
        foreach ($this->lists() as $name => [$as, $uri]) {
            foreach (['per_page=0', 'per_page=101', 'per_page=-1', 'per_page=abc', 'per_page=1.5', 'page=0', 'page=-1', 'page=abc', 'page=99999999999999999999', 'page[]=1'] as $query) {
                $response = $as()->getJson($uri.(str_contains($uri, '?') ? '&' : '?').$query);
                $this->assertApiError($response, 422);
                $this->assertNotEmpty(array_intersect(['page', 'per_page'], array_keys($response->json('errors'))), "{$name} {$query}: the field is named");
            }
            $this->assertApiSuccess($as()->getJson($uri.(str_contains($uri, '?') ? '&' : '?').'per_page=100&page=1'));
        }
    }

    public function test_empty_datasets_answer_an_empty_first_page(): void
    {
        $empty = Factory::factory()->create();
        $stranger = $this->customer();
        foreach ([
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/orders'),
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/customers'),
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/employees'),
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/payments'),
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/expenses'),
            fn () => $this->asOwnerOf($empty)->getJson('/api/v1/organization/activity'),
            fn () => $this->signedInAs($stranger)->getJson('/api/v1/customer/orders'),
            fn () => $this->signedInAs($stranger)->getJson('/api/v1/notifications'),
        ] as $call) {
            $response = $call();
            $this->assertSame([], $this->assertApiSuccess($response)['items']);
            $this->assertSame(['current_page' => 1, 'per_page' => 20, 'total' => 0, 'last_page' => 1], $response->json('meta.pagination'));
        }
    }

    public function test_ties_on_the_timestamp_are_broken_by_id_newest_first(): void
    {
        $ids = DB::table('orders')->where('factory_id', $this->a['factory']->id)->orderByDesc('id')->pluck('id')->all();
        $this->assertSame(1, DB::table('orders')->where('factory_id', $this->a['factory']->id)->distinct()->count('created_at'), 'fixture: one timestamp');

        $listed = array_column($this->assertApiSuccess($this->asOwnerOf($this->a['factory'])->getJson('/api/v1/organization/orders?per_page=100'))['items'], 'id');

        $this->assertSame($ids, $listed);
    }

    public function test_order_filters_combine_and_respect_the_tashkent_day(): void
    {
        $owner = fn () => $this->asOwnerOf($this->a['factory']);
        $list = fn (string $q) => array_column($this->assertApiSuccess($owner()->getJson('/api/v1/organization/orders?per_page=100&'.$q))['items'], 'id');
        $late = $this->manualOrder($this->a);
        $early = $this->manualOrder($this->a);
        // 23:59:59 on Sep 29 and 00:00:00 on Sep 30, Tashkent (UTC+5).
        DB::table('orders')->where('id', $late->id)->update(['created_at' => '2026-09-29 18:59:59']);
        DB::table('orders')->where('id', $early->id)->update(['created_at' => '2026-09-29 19:00:00']);

        $this->assertContains($late->id, $list('from=2026-09-29&to=2026-09-29'));
        $this->assertNotContains($early->id, $list('from=2026-09-29&to=2026-09-29'));
        $this->assertSame([$early->id], $list('from=2026-09-30&to=2026-09-30'));
        $this->assertSame([], $list('from=2026-10-01'));
        $this->assertSame([$early->id], $list('from=2026-09-30&status=pending'));
        $this->assertSame([], $list('from=2026-09-30&status=completed'));
        $this->assertApiError($owner()->getJson('/api/v1/organization/orders?from=2026-09-30&to=2026-09-29'), 422);
        $this->assertApiError($owner()->getJson('/api/v1/organization/orders?from=2026-02-30'), 422);
        $this->assertApiError($owner()->getJson('/api/v1/organization/orders?status=bogus'), 422);
    }

    public function test_search_is_literal_bounded_and_tenant_scoped(): void
    {
        $owner = fn () => $this->asOwnerOf($this->a['factory']);
        // The search also matches the digits of a phone ("100%" → phones with 100):
        // fixed phones without them here, and only these three records are compared,
        // since the other customers' random phones may contain 100.
        FactoryCustomerFactory::new()->for($this->a['factory'])->create(['name' => 'Ali 100% Toza_mijoz', 'phone' => '+998905550001']);
        FactoryCustomerFactory::new()->for($this->a['factory'])->create(['name' => 'Ali 1000 Tozamijoz', 'phone' => '+998905550002']);
        FactoryCustomerFactory::new()->for($this->b['factory'])->create(['name' => 'Ali 100% Toza_mijoz (B)', 'phone' => '+998905550003']);
        $mine = ['Ali 100% Toza_mijoz', 'Ali 1000 Tozamijoz', 'Ali 100% Toza_mijoz (B)'];
        $names = fn (string $q) => array_values(array_intersect(
            array_column($this->assertApiSuccess($owner()->getJson('/api/v1/organization/customers?search='.rawurlencode($q)))['items'], 'name'),
            $mine,
        ));

        $this->assertSame(['Ali 100% Toza_mijoz'], $names('100%'), '% is literal');
        $this->assertSame(['Ali 100% Toza_mijoz'], $names('Toza_'), '_ is literal');
        $this->assertCount(2, $names('ali 100'), 'case-insensitive');
        $this->assertSame([], $names('(B)'), 'never another tenant');
        $this->assertApiError($owner()->getJson('/api/v1/organization/customers?search='.str_repeat('a', 101)), 422);
        $this->assertApiSuccess($owner()->getJson('/api/v1/organization/customers?search='.str_repeat('a', 100)));
    }

    public function test_lists_without_a_query_guard_stay_constant_as_rows_grow(): void
    {
        $count = function (callable $as, string $uri): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->assertApiSuccess($as()->getJson($uri));
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };
        $guarded = [
            [fn () => $this->asOwnerOf($this->a['factory']), '/api/v1/organization/employees?per_page=100', fn () => $this->employeeOf($this->a['factory'])],
            [fn () => $this->asOwnerOf($this->a['factory']), '/api/v1/organization/audit-logs?per_page=100', fn () => $this->payOnce($this->manualOrder($this->a))],
            [fn () => $this->signedInAs($this->customerUser), '/api/v1/notifications?per_page=100', fn () => DB::table('notifications')->insert(['id' => (string) Str::uuid(),
                'type' => 'order.ready', 'notifiable_type' => 'user', 'notifiable_id' => $this->customerUser->id, 'factory_id' => $this->a['factory']->id,
                'source_key' => 'qa:'.Str::random(8), 'data' => '{"order_id": 1}', 'created_at' => now(), 'updated_at' => now()])],
            [fn () => $this->signedInAs($this->admin), '/api/v1/admin/factories?per_page=100', fn () => Factory::factory()->create()],
            [fn () => $this->signedInAs($this->admin), '/api/v1/admin/subscription-payments?per_page=100',
                fn () => $this->app->make(SubscriptionLifecycle::class)->recordPayment($this->admin, $this->a['factory'], ['amount' => 1_000, 'method' => 'cash'])],
            [fn () => $this->signedInAs($this->admin), '/api/v1/admin/audit-logs?per_page=100', fn () => Factory::factory()->create()],
        ];

        foreach ($guarded as [$as, $uri, $grow]) {
            $before = $count($as, $uri);
            foreach (range(1, 6) as $_) {
                $grow();
            }
            $this->assertSame($before, $count($as, $uri), "{$uri}: the query count does not grow with the rows");
        }
    }
}
