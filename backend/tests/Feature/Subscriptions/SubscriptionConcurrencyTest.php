<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Models\Factory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Two Super Admin sessions changing one factory's subscription at once, on
 * two real database connections: the factory row lock serializes them.
 * Data is committed and removed again in tearDown.
 */
class SubscriptionConcurrencyTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    protected array $connectionsToTransact = [];

    private ?Factory $factory = null;

    private ?User $admin = null;

    /** @var list<int> */
    private array $plans = [];

    protected function tearDown(): void
    {
        DB::connection('pgsql_second')->rollBack();
        DB::disconnect('pgsql_second');
        DB::statement('SET lock_timeout = 0');

        if ($this->factory !== null) {
            $id = $this->factory->id;
            DB::table('audit_logs')->where('factory_id', $id)->delete();
            DB::table('audit_logs')->where('actor_id', $this->admin?->id)->delete();
            DB::table('subscription_payments')->where('factory_id', $id)->delete();
            $planIds = [...$this->plans, ...DB::table('subscriptions')->where('factory_id', $id)->pluck('subscription_plan_id')->all()];
            DB::table('subscriptions')->where('factory_id', $id)->delete();
            DB::table('subscription_plans')->whereIn('id', $planIds)
                ->whereNotExists(fn ($q) => $q->from('subscriptions')->whereColumn('subscriptions.subscription_plan_id', 'subscription_plans.id'))->delete();
            DB::table('factories')->where('id', $id)->delete();
            DB::table('users')->whereIn('id', array_filter([$this->factory->owner_id, $this->admin?->id]))->delete();
        }

        parent::tearDown();
    }

    public function test_a_change_waits_for_a_concurrent_one_on_the_same_factory(): void
    {
        $this->factory = Factory::factory()->withoutSubscription()->create();
        $this->admin = User::factory()->superAdmin()->create();
        $plan = $this->planWith(['analytics' => true], ['trial_days' => 14]);
        $this->plans[] = $plan->id;
        $lifecycle = $this->app->make(SubscriptionLifecycle::class);

        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_second');
        $other->beginTransaction();
        // FOR NO KEY UPDATE conflicts with the action's FOR UPDATE but not with
        // the FOR KEY SHARE of its foreign-key checks: only the lock is tested.
        $other->select('SELECT id FROM factories WHERE id = ? FOR NO KEY UPDATE', [$this->factory->id]);

        DB::statement("SET lock_timeout = '300ms'");
        try {
            $lifecycle->assign($this->admin, $this->factory, $plan);
            $this->fail('An assignment did not wait for the concurrent change.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), 'lock timeout');
        }
        DB::statement('SET lock_timeout = 0');
        $other->rollBack();

        $this->assertSame('trialing', $lifecycle->assign($this->admin, $this->factory, $plan)->status->value);
        $other->beginTransaction(); // for tearDown's rollBack
    }
}
