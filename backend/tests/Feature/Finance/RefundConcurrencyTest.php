<?php

namespace Tests\Feature\Finance;

use App\Domain\DomainRuleViolation;
use App\Domain\Payments\RecordRefund;
use App\Enums\PaymentMethod;
use App\Models\Factory;
use App\Models\Order;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsFinance;
use Tests\TestCase;

/**
 * Two cashiers refunding one order's credit at the same time, on two real
 * database connections. Data is committed (no wrapping transaction) and
 * removed again in tearDown.
 */
class RefundConcurrencyTest extends TestCase
{
    use ActsInOrganization, BuildsFinance, RefreshDatabase;

    /** Commit for real: the second connection must see the rows. */
    protected array $connectionsToTransact = [];

    private ?Factory $factory = null;

    protected function tearDown(): void
    {
        DB::connection('pgsql_second')->rollBack();
        DB::disconnect('pgsql_second');
        DB::statement('SET lock_timeout = 0');

        if ($this->factory !== null) {
            $id = $this->factory->id;
            // The history is append-only in PostgreSQL; lift that for this test's own rows only.
            DB::transaction(function () use ($id) {
                DB::statement('ALTER TABLE order_status_histories DISABLE TRIGGER order_status_histories_append_only');
                DB::table('order_status_histories')->where('factory_id', $id)->delete();
                DB::statement('ALTER TABLE order_status_histories ENABLE TRIGGER order_status_histories_append_only');
            });
            $tables = DB::table('information_schema.columns')->where('table_schema', 'public')->where('column_name', 'factory_id')
                ->where('table_name', '!=', 'factories')->pluck('table_name');
            // Foreign keys decide the order; retry until every table is empty for this factory.
            for ($pass = 0; $pass < 6; $pass++) {
                foreach ($tables as $table) {
                    try {
                        DB::table($table)->where('factory_id', $id)->delete();
                    } catch (QueryException) {
                        // A dependent row still exists; the next pass removes it.
                    }
                }
            }
            DB::table('factories')->where('id', $id)->delete();
            DB::table('users')->where('id', $this->factory->owner_id)->delete();

            foreach ($tables as $table) {
                $this->assertSame(0, DB::table($table)->where('factory_id', $id)->count(), "{$table} left rows behind");
            }
        }

        parent::tearDown();
    }

    public function test_concurrent_refunds_are_serialized_and_never_exceed_the_credit(): void
    {
        $catalog = $this->factoryWithCatalog();
        $this->factory = $catalog['factory'];
        $order = $this->closedPaidOrder($catalog, 50_000);
        $this->actAsTenant($this->factory);
        $this->assertSame(50_000, $order->credit_amount);

        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_second');

        // Cashier B is in the middle of a refund: holds the order row.
        $other->beginTransaction();
        $other->select('SELECT id FROM orders WHERE id = ? FOR UPDATE', [$order->id]);

        // Cashier A must wait for B, not read the stale credit.
        DB::statement("SET lock_timeout = '300ms'");
        try {
            (new RecordRefund)->handle($order, 30_000, PaymentMethod::CASH);
            $this->fail('A refund did not wait for the concurrent one.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), 'lock timeout');
        }
        DB::statement('SET lock_timeout = 0');
        $this->assertSame(0, DB::table('payments')->where('order_id', $order->id)->where('type', 'refund')->count());

        // B refunds 30,000 and commits.
        $other->insert("INSERT INTO payments (factory_id, order_id, type, method, status, amount, paid_at, created_at, updated_at)
            VALUES (?, ?, 'refund', 'cash', 'completed', 30000, now(), now(), now())", [$this->factory->id, $order->id]);
        $other->update('UPDATE orders SET paid_amount = paid_amount - 30000 WHERE id = ?', [$order->id]);
        $other->commit();

        // A now sees 20,000 of credit: its 30,000 is refused, 20,000 goes through.
        try {
            (new RecordRefund)->handle($order, 30_000, PaymentMethod::CASH);
            $this->fail('A refund above the remaining credit was accepted.');
        } catch (DomainRuleViolation $e) {
            $this->assertSame(RecordRefund::EXCEEDS_CREDIT, $e->rule);
        }
        (new RecordRefund)->handle($order, 20_000, PaymentMethod::CASH);

        $fresh = Order::withoutGlobalScopes()->findOrFail($order->id);
        $this->assertSame([0, 0], [$fresh->paid_amount, $fresh->credit_amount]);
        $this->assertSame(50_000, (int) DB::table('payments')->where('order_id', $order->id)->where('type', 'refund')->sum('amount'));
        $other->beginTransaction(); // for tearDown's rollBack
    }
}
