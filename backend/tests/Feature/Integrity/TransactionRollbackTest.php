<?php

namespace Tests\Feature\Integrity;

use App\Models\Factory;
use App\Models\User;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsCustomers;
use Tests\Concerns\BuildsOrders;
use Tests\Concerns\BuildsPricedOrders;
use Tests\TestCase;

/**
 * Phase 15 (QF5): multi-write workflows are all-or-nothing. A database
 * trigger makes one write fail — usually the last one, the audit entry —
 * and the test proves nothing of the workflow persisted, then lifts the
 * fault and shows the same request succeeds. The triggers live inside the
 * test's transaction and disappear with it.
 */
class TransactionRollbackTest extends TestCase
{
    use ActsInOrganization, BuildsCustomers, BuildsOrders, BuildsPricedOrders, RefreshDatabase;

    private const TABLES = ['users', 'factory_customers', 'orders', 'order_items', 'order_status_histories', 'payments', 'expenses', 'media',
        'employees', 'employee_permissions', 'subscriptions', 'subscription_payments', 'audit_logs', 'notifications', 'idempotency_keys', 'jobs'];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('filesystems.default'));
    }

    /** Makes every $event on $table fail until stopFailing(). */
    private function failOn(string $table, string $event = 'INSERT'): void
    {
        DB::unprepared("CREATE OR REPLACE FUNCTION qa_injected_failure() RETURNS trigger LANGUAGE plpgsql AS \$\$
            BEGIN RAISE EXCEPTION 'QA injected failure on %', TG_TABLE_NAME; END \$\$");
        DB::unprepared("CREATE TRIGGER qa_injected_failure BEFORE {$event} ON {$table} FOR EACH ROW EXECUTE FUNCTION qa_injected_failure()");
    }

    private function stopFailing(string $table): void
    {
        DB::unprepared("DROP TRIGGER qa_injected_failure ON {$table}");
    }

    /** Every row of the tables a workflow can touch, hashed. */
    private function snapshot(): array
    {
        return collect(self::TABLES)->mapWithKeys(fn (string $t) => [$t => DB::selectOne(
            "SELECT count(*) AS n, coalesce(md5(string_agg(md5(x::text), '' ORDER BY md5(x::text))), '-') AS h FROM {$t} x")])->map(fn ($r) => "{$r->n}:{$r->h}")->all();
    }

    private function assertFailedWithoutTrace(TestResponse $response, array $before): void
    {
        $response->assertStatus(500)->assertJsonPath('success', false);
        $this->assertStringNotContainsString('QA injected failure', (string) $response->getContent(), 'nothing internal leaks');
        $this->assertSame($before, $this->snapshot(), 'nothing of the failed workflow persisted');
    }

    private function receipt(): UploadedFile
    {
        return UploadedFile::fake()->image('r.png', 64, 64);
    }

    public function test_order_placement_rolls_back_entirely_when_its_last_or_a_middle_write_fails(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $place = fn () => $this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders", ['items' => $this->referenceItems($c)]);
        $before = $this->snapshot();

        foreach (['audit_logs', 'order_items', 'order_status_histories'] as $table) {
            $this->failOn($table);
            $this->assertFailedWithoutTrace($place(), $before);
            $this->stopFailing($table);
        }

        $place()->assertStatus(201);
        $this->assertSame(1, DB::table('orders')->count());
    }

    public function test_a_manual_order_rolls_back_entirely(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $record = FactoryCustomerFactory::new()->for($c['factory'])->create();
        $before = $this->snapshot();

        $this->failOn('audit_logs');
        $this->assertFailedWithoutTrace($this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/orders', ['factory_customer_id' => $record->id, 'items' => $this->referenceItems($c)]), $before);
        $this->stopFailing('audit_logs');
        $this->asOwnerOf($c['factory'])->postJson('/api/v1/organization/orders', ['factory_customer_id' => $record->id, 'items' => $this->referenceItems($c)])->assertStatus(201);
    }

    public function test_final_pricing_rolls_back_entirely(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $owner = fn () => $this->asOwnerOf($c['factory']);
        foreach (['accept' => [], 'status' => ['status' => 'received']] as $action => $body) {
            $owner()->postJson("/api/v1/organization/orders/{$order->id}/{$action}", $body)->assertOk();
        }
        $owner()->postJson("/api/v1/organization/orders/{$order->id}/status", ['status' => 'measuring'])->assertOk();
        $wash = $order->items()->where('service_id', $c['wash']->id)->first();
        $owner()->postJson("/api/v1/organization/orders/{$order->id}/items/{$wash->id}/measurement", ['length' => '3.40', 'width' => '2.10'])->assertOk();
        $before = $this->snapshot();

        $this->failOn('audit_logs');
        $this->assertFailedWithoutTrace($owner()->postJson("/api/v1/organization/orders/{$order->id}/finalize"), $before);
        $this->stopFailing('audit_logs');
        $this->assertNull($order->fresh()->final_total);
        $owner()->postJson("/api/v1/organization/orders/{$order->id}/finalize")->assertOk();
        $this->assertNotNull($order->fresh()->final_total);
    }

    public function test_a_payment_never_persists_without_the_paid_amount_and_vice_versa(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $pay = fn () => $this->asOwnerOf($c['factory'])->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 50_000, 'method' => 'cash']);
        $before = $this->snapshot();

        // The order update comes after the payment row; the audit after both.
        foreach ([['orders', 'UPDATE'], ['audit_logs', 'INSERT']] as [$table, $event]) {
            $this->failOn($table, $event);
            $this->assertFailedWithoutTrace($pay(), $before);
            $this->stopFailing($table);
        }
        $this->assertSame(0, $order->fresh()->paid_amount);

        $pay()->assertStatus(201);
        $this->assertSame(50_000, $order->fresh()->paid_amount);
    }

    public function test_an_idempotent_payment_that_fails_keeps_no_key_and_can_be_retried(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $pay = fn () => $this->asOwnerOf($c['factory'])->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 50_000, 'method' => 'cash'],
            ['Idempotency-Key' => 'qa-rollback-key-0001']);
        $before = $this->snapshot();

        $this->failOn('audit_logs');
        $this->assertFailedWithoutTrace($pay(), $before);
        $this->stopFailing('audit_logs');

        $pay()->assertStatus(201)->assertHeaderMissing('Idempotent-Replayed');
        $this->assertSame(1, DB::table('idempotency_keys')->count());
    }

    public function test_a_refund_rolls_back_entirely(): void
    {
        config(['app.debug' => false]);
        $c = $this->factoryWithCatalog();
        $order = $this->manualOrder($c);
        $owner = fn () => $this->asOwnerOf($c['factory']);
        $owner()->postJson("/api/v1/organization/orders/{$order->id}/payments", ['amount' => 30_000, 'method' => 'card'])->assertStatus(201);
        $owner()->postJson("/api/v1/organization/orders/{$order->id}/cancel", ['reason' => 'Customer asked'])->assertOk();
        $before = $this->snapshot();

        foreach ([['orders', 'UPDATE'], ['audit_logs', 'INSERT']] as [$table, $event]) {
            $this->failOn($table, $event);
            $this->assertFailedWithoutTrace($owner()->postJson("/api/v1/organization/orders/{$order->id}/refunds", ['amount' => 30_000, 'method' => 'cash']), $before);
            $this->stopFailing($table);
        }

        $owner()->postJson("/api/v1/organization/orders/{$order->id}/refunds", ['amount' => 30_000, 'method' => 'cash'])->assertStatus(201);
        $this->assertSame(0, $order->fresh()->credit_amount);
    }

    public function test_an_expense_and_its_receipt_roll_back_together_and_no_file_is_left(): void
    {
        config(['app.debug' => false]);
        $factory = Factory::factory()->create();
        $create = fn () => $this->asOwnerOf($factory)->post('/api/v1/organization/expenses',
            ['category' => 'water', 'amount' => 120_000, 'spent_on' => now('Asia/Tashkent')->format('Y-m-d'), 'receipt' => $this->receipt()], ['Accept' => 'application/json']);
        $before = $this->snapshot();

        foreach (['audit_logs', 'media'] as $table) {
            $this->failOn($table);
            $this->assertFailedWithoutTrace($create(), $before);
            $this->stopFailing($table);
            $this->assertSame([], Storage::disk(config('filesystems.default'))->allFiles(), "no orphaned file after a failure on {$table}");
        }

        $create()->assertStatus(201);
        $this->assertCount(1, Storage::disk(config('filesystems.default'))->allFiles());
    }

    public function test_a_subscription_payment_rolls_back_entirely(): void
    {
        config(['app.debug' => false]);
        $factory = Factory::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $pay = fn () => $this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/subscription/payments", ['amount' => 199_000, 'method' => 'bank_transfer']);
        $before = $this->snapshot();

        foreach ([['subscriptions', 'UPDATE'], ['audit_logs', 'INSERT']] as [$table, $event]) {
            $this->failOn($table, $event);
            $this->assertFailedWithoutTrace($pay(), $before);
            $this->stopFailing($table);
        }

        $pay()->assertStatus(201);
        $this->assertSame(1, DB::table('subscription_payments')->count());
    }

    public function test_employee_creation_leaves_no_account_behind(): void
    {
        config(['app.debug' => false]);
        $this->seedPermissions();
        $factory = Factory::factory()->create();
        $create = fn () => $this->asOwnerOf($factory)->postJson('/api/v1/organization/employees', ['first_name' => 'Jasur', 'last_name' => 'Aliyev',
            'phone' => '+998 90 777 66 55', 'password' => 'Worker1234', 'password_confirmation' => 'Worker1234']);
        $before = $this->snapshot();

        foreach (['employees', 'audit_logs'] as $table) {
            $this->failOn($table);
            $this->assertFailedWithoutTrace($create(), $before);
            $this->stopFailing($table);
        }

        $create()->assertStatus(201);
    }

    public function test_a_failing_notification_never_undoes_the_business_change(): void
    {
        config(['app.debug' => false, 'queue.default' => 'database']);
        $c = $this->factoryWithCatalog();
        $customer = $this->customer();
        $orderId = $this->signedInAs($customer)->postJson("/api/v1/customer/factories/{$c['factory']->id}/orders", ['items' => $this->referenceItems($c)])
            ->assertStatus(201)->json('data.order.id');
        DB::table('jobs')->delete();

        // The acceptance commits; publishing its notification is separate work on the queue.
        $this->asOwnerOf($c['factory'])->postJson("/api/v1/organization/orders/{$orderId}/accept")->assertOk();
        $this->assertSame('accepted', DB::table('orders')->where('id', $orderId)->value('status'));
        $this->assertSame(1, DB::table('jobs')->count(), 'queued after the commit');
        $this->assertSame(0, DB::table('notifications')->where('type', 'order.accepted')->count(), 'nothing published inside the request');

        // The worker cannot store notifications (its own transaction, as in a separate process).
        $this->failOn('notifications');
        $job = app('queue')->connection('database')->pop();
        try {
            DB::transaction(fn () => $job->fire());
            $this->fail('The injected failure did not reach the job.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('QA injected failure', $e->getMessage());
        }
        $this->stopFailing('notifications');

        $this->assertSame('accepted', DB::table('orders')->where('id', $orderId)->value('status'), 'the business change stands');
        $this->assertSame(1, DB::table('order_status_histories')->where('order_id', $orderId)->where('to_status', 'accepted')->count());
        $this->assertSame(0, DB::table('notifications')->where('type', 'order.accepted')->count());

        // Retried once the cause is gone, it publishes exactly once.
        $job->release();
        Artisan::call('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true]);
        $this->assertSame(1, DB::table('notifications')->where('type', 'order.accepted')->count());
    }
}
