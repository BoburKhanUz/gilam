<?php

namespace Tests\Feature\Pricing;

use App\Domain\Pricing\ChangeServicePrice;
use App\Models\Factory;
use App\Models\Service;
use Database\Factories\FactoryFactory;
use Database\Factories\ServiceFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two admins changing one price at the same time, on two real database
 * connections. Data is committed (no wrapping transaction) and removed again
 * in tearDown.
 */
class PriceChangeConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    /** Commit for real: the second connection must see the rows. */
    protected array $connectionsToTransact = [];

    private ?Factory $factory = null;

    protected function tearDown(): void
    {
        DB::connection('pgsql_second')->rollBack();
        DB::disconnect('pgsql_second');
        DB::statement('SET lock_timeout = 0');

        if ($this->factory !== null) {
            $serviceIds = DB::table('services')->where('factory_id', $this->factory->id)->pluck('id');
            DB::table('audit_logs')->where('factory_id', $this->factory->id)->delete();
            DB::table('service_prices')->whereIn('service_id', $serviceIds)->delete();
            DB::table('services')->whereIn('id', $serviceIds)->delete();
            DB::table('subscriptions')->where('factory_id', $this->factory->id)->delete();
            DB::table('subscription_plans')->where('code', FactoryFactory::TEST_PLAN)
                ->whereNotExists(fn ($q) => $q->from('subscriptions')->whereColumn('subscriptions.subscription_plan_id', 'subscription_plans.id'))->delete();
            DB::table('factories')->where('id', $this->factory->id)->delete();
            DB::table('users')->where('id', $this->factory->owner_id)->delete();
        }

        parent::tearDown();
    }

    public function test_concurrent_price_changes_are_serialized_and_never_overlap(): void
    {
        $this->factory = Factory::factory()->create();
        /** @var Service $service */
        $service = ServiceFactory::new()->for($this->factory)->priced(12_000)->create();

        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_second');

        // Admin B is in the middle of a price change: holds the service row.
        $other->beginTransaction();
        $other->select('SELECT id FROM services WHERE id = ? FOR UPDATE', [$service->id]);

        // Admin A must wait for B, not race it.
        DB::statement("SET lock_timeout = '300ms'");
        try {
            $this->app->make(ChangeServicePrice::class)->handle($service, 13_000);
            $this->fail('A price change did not wait for the concurrent one.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), 'lock timeout');
        }
        DB::statement('SET lock_timeout = 0');

        // B finishes its change (14,000) and commits. Whole seconds, truncated like
        // the application's own writes: PostgreSQL would round now() into the
        // timestamp(0) column and could land a second after A's truncated time.
        $other->update("UPDATE service_prices SET effective_to = date_trunc('second', now()) WHERE service_id = ? AND effective_to IS NULL", [$service->id]);
        $other->insert("INSERT INTO service_prices (factory_id, service_id, amount, effective_from, created_at) VALUES (?, ?, 14000, date_trunc('second', now()), now())",
            [$this->factory->id, $service->id]);
        $other->commit();

        // A now proceeds and closes B's period.
        $this->app->make(ChangeServicePrice::class)->handle($service, 13_000);

        $rows = DB::table('service_prices')->where('service_id', $service->id)->orderBy('id')->get();
        $this->assertSame([12_000, 14_000, 13_000], $rows->pluck('amount')->map(fn ($a) => (int) $a)->all());
        $this->assertSame(1, $rows->whereNull('effective_to')->count());
        $this->assertSame(13_000, (int) $rows->last()->amount);
        $other->beginTransaction(); // for tearDown's rollBack
    }
}
