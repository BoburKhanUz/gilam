<?php

namespace Tests\Feature\Idempotency;

use App\Http\Middleware\EnsureIdempotency;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\Pool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Phase 15, QF2: identical requests with one key, sent at the same instant
 * from separate PHP processes (separate database sessions) through the
 * whole HTTP kernel, produce exactly one write; every caller gets the same
 * answer. Data is committed (no wrapping transaction) and removed again in
 * tearDown.
 */
class IdempotencyConcurrencyTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, RefreshDatabase;

    private const PROCESSES = 8;

    protected array $connectionsToTransact = [];

    /** @var list<int> */
    private array $factories = [];

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        DB::statement('SET lock_timeout = 0');
        if (config('database.connections.pgsql_second') !== null) {
            if (DB::connection('pgsql_second')->transactionLevel() > 0) {
                DB::connection('pgsql_second')->rollBack();
            }
            DB::disconnect('pgsql_second');
        }
        $this->cleanUp();

        parent::tearDown();
    }

    /** Removes everything the committed fixtures and requests created. */
    private function cleanUp(): void
    {
        $factories = $this->factories;
        $owners = DB::table('factories')->whereIn('id', $factories)->pluck('owner_id')->all();
        $users = [...$this->users, ...$owners, ...DB::table('factory_customers')->whereIn('factory_id', $factories)->whereNotNull('user_id')->pluck('user_id')->all()];
        $orders = DB::table('orders')->whereIn('factory_id', $factories)->pluck('id')->all();

        // The history is append-only and the snapshots immutable by design;
        // only this cleanup may lift that, for its own rows.
        foreach (['order_status_histories' => 'order_status_histories_append_only', 'order_items' => 'order_items_snapshot_immutable', 'orders' => 'orders_calculation_immutable'] as $table => $trigger) {
            DB::statement("ALTER TABLE {$table} DISABLE TRIGGER {$trigger}");
        }
        try {
            DB::table('idempotency_keys')->whereIn('user_id', $users)->delete();
            DB::table('notifications')->whereIn('factory_id', $factories)->delete();
            DB::table('audit_logs')->whereIn('factory_id', $factories)->orWhereIn('actor_id', $users)->delete();
            DB::table('payments')->whereIn('order_id', $orders)->delete();
            DB::table('order_status_histories')->whereIn('order_id', $orders)->delete();
            DB::table('order_items')->whereIn('order_id', $orders)->delete();
            DB::table('orders')->whereIn('id', $orders)->delete();
            DB::table('factory_customers')->whereIn('factory_id', $factories)->delete();
            DB::table('subscription_payments')->whereIn('factory_id', $factories)->delete();
            $plans = DB::table('subscriptions')->whereIn('factory_id', $factories)->pluck('subscription_plan_id')->all();
            DB::table('subscriptions')->whereIn('factory_id', $factories)->delete();
            DB::table('service_prices')->whereIn('service_id', DB::table('services')->whereIn('factory_id', $factories)->pluck('id'))->delete();
            DB::table('services')->whereIn('factory_id', $factories)->delete();
            DB::table('subscription_plans')->whereIn('id', $plans)->whereNotExists(fn ($q) => $q->from('subscriptions')->whereColumn('subscriptions.subscription_plan_id', 'subscription_plans.id'))->delete();
            DB::table('customer_profiles')->whereIn('user_id', $users)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $users)->delete();
            DB::table('factories')->whereIn('id', $factories)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
        } finally {
            foreach (['order_status_histories' => 'order_status_histories_append_only', 'order_items' => 'order_items_snapshot_immutable', 'orders' => 'orders_calculation_immutable'] as $table => $trigger) {
                DB::statement("ALTER TABLE {$table} ENABLE TRIGGER {$trigger}");
            }
        }
        $this->assertSame(0, DB::table('orders')->whereIn('factory_id', $factories)->count());
    }

    /**
     * Sends the same request with the same key from PROCESSES processes at
     * once; returns their decoded answers.
     *
     * @return list<array{status: int, replayed: bool, body: string}>
     */
    private function storm(string $uri, string $token, array $body): array
    {
        $spec = ['method' => 'POST', 'uri' => $uri, 'token' => $token, 'key' => (string) Str::uuid(), 'body' => $body, 'at' => microtime(true) + 3];
        $script = base_path('tests/Support/idempotent_request.php');

        $results = Process::pool(function (Pool $pool) use ($spec, $script) {
            foreach (range(1, self::PROCESSES) as $i) {
                $pool->as("p{$i}")->timeout(60)->command(['php', $script, json_encode($spec)]);
            }
        })->start()->wait();

        return $results->collect()->map(function ($result) {
            $this->assertTrue($result->successful(), $result->errorOutput());

            return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        })->values()->all();
    }

    /** @param list<array{status: int, replayed: bool, body: string}> $answers */
    private function assertOneWriteOneAnswer(array $answers): void
    {
        $this->assertSame(array_fill(0, self::PROCESSES, 201), array_column($answers, 'status'), json_encode($answers));
        $this->assertSame(1, count(array_filter($answers, fn ($a) => ! $a['replayed'])), 'exactly one request did the work');
        $this->assertCount(1, array_unique(array_column($answers, 'body')), 'every caller got the same answer');
    }

    public function test_simultaneous_identical_order_placements_create_one_order(): void
    {
        $c = $this->factoryWithCatalog();
        $this->factories[] = $c['factory']->id;
        $customer = $this->customer();
        $this->users[] = $customer->id;

        $answers = $this->storm("/api/v1/customer/factories/{$c['factory']->id}/orders", $this->tokenFor($customer), ['items' => $this->referenceItems($c)]);

        $this->assertOneWriteOneAnswer($answers);
        $this->assertSame(1, DB::table('orders')->where('factory_id', $c['factory']->id)->count());
        $this->assertSame(1, DB::table('order_status_histories')->where('factory_id', $c['factory']->id)->count());
        $this->assertSame(1, DB::table('audit_logs')->where('factory_id', $c['factory']->id)->where('action', 'order.created')->count());
        $this->assertSame(1, DB::table('idempotency_keys')->where('user_id', $customer->id)->count());
    }

    public function test_simultaneous_identical_payments_record_one_payment(): void
    {
        $c = $this->factoryWithCatalog();
        $this->factories[] = $c['factory']->id;
        $order = $this->manualOrder($c);

        $answers = $this->storm("/api/v1/organization/orders/{$order->id}/payments", $this->tokenFor($c['factory']->owner), ['amount' => 10_000, 'method' => 'cash']);

        $this->assertOneWriteOneAnswer($answers);
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count());
        $this->assertSame(10_000, (int) DB::table('orders')->where('id', $order->id)->value('paid_amount'));
    }

    public function test_simultaneous_identical_subscription_payments_extend_the_term_once(): void
    {
        $factory = Factory::factory()->create();
        $this->factories[] = $factory->id;
        $admin = User::factory()->superAdmin()->create();
        $this->users[] = $admin->id;
        $before = DB::table('subscriptions')->where('factory_id', $factory->id)->value('current_period_ends_at');

        $answers = $this->storm("/api/v1/admin/factories/{$factory->id}/subscription/payments", $this->tokenFor($admin), ['amount' => 199_000, 'method' => 'bank_transfer']);

        $this->assertOneWriteOneAnswer($answers);
        $this->assertSame(1, DB::table('subscription_payments')->where('factory_id', $factory->id)->count());
        $after = DB::table('subscriptions')->where('factory_id', $factory->id)->value('current_period_ends_at');
        $this->assertNotSame($before, $after);
        $this->assertSame(1, DB::table('audit_logs')->where('factory_id', $factory->id)->where('action', 'subscription.renewed')->count());
    }

    public function test_a_request_waits_for_the_holder_of_its_key_and_answers_409_after_the_lock_timeout(): void
    {
        $c = $this->factoryWithCatalog();
        $this->factories[] = $c['factory']->id;
        $order = $this->manualOrder($c);
        $owner = $c['factory']->owner;
        $key = (string) Str::uuid();
        $route = 'v1.organization.orders.payments.store';

        // Another session holds the key: its request is still running.
        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_second');
        $other->beginTransaction();
        $other->table('idempotency_keys')->insert(['user_id' => $owner->id, 'operation' => $route, 'key' => $key, 'fingerprint' => str_repeat('0', 64),
            'response_status' => 200, 'response_body' => '', 'created_at' => now(), 'expires_at' => now()->addDay()]);

        config(['platform.idempotency.lock_timeout_ms' => 300]);
        $waited = microtime(true);
        $busy = $this->asOwnerOf($c['factory'])->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 1_000, 'method' => 'cash'], [EnsureIdempotency::HEADER => $key]);
        $this->assertGreaterThanOrEqual(0.3, microtime(true) - $waited, 'it waited for the holder');
        $busy->assertStatus(409)->assertHeader('Retry-After', '1')->assertJsonPath('code', EnsureIdempotency::IN_PROGRESS);
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->count());

        // The holder failed: its claim disappears and the retry does the work.
        $other->rollBack();
        $this->asOwnerOf($c['factory'])->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 1_000, 'method' => 'cash'], [EnsureIdempotency::HEADER => $key])
            ->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, DB::table('payments')->where('order_id', $order->id)->count());
        $this->assertSame(0, DB::table('idempotency_keys')->where('key', $key)->where('response_body', '')->count(), 'no claim is ever committed without its result');
    }

    public function test_the_table_refuses_malformed_keys_and_non_success_results(): void
    {
        $this->expectException(QueryException::class);
        $user = $this->customer();
        $this->users[] = $user->id;

        DB::table('idempotency_keys')->insert(['user_id' => $user->id, 'operation' => 'op', 'key' => 'too-short', 'fingerprint' => str_repeat('0', 64),
            'response_status' => 500, 'response_body' => '{}', 'created_at' => now(), 'expires_at' => now()->addDay()]);
    }
}
