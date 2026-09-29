<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\DomainRuleViolation;
use App\Domain\Employees\CreateEmployee;
use App\Models\Factory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/**
 * Two owners' sessions adding the last allowed employee at the same time,
 * on two real database connections (D4: the factory row lock serializes
 * them). Data is committed and removed again in tearDown.
 */
class EmployeeLimitConcurrencyTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, RefreshDatabase;

    protected array $connectionsToTransact = [];

    private ?Factory $factory = null;

    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        DB::connection('pgsql_second')->rollBack();
        DB::disconnect('pgsql_second');
        DB::statement('SET lock_timeout = 0');

        if ($this->factory !== null) {
            $id = $this->factory->id;
            $userIds = DB::table('employees')->where('factory_id', $id)->pluck('user_id')->all();
            DB::table('audit_logs')->where('factory_id', $id)->delete();
            DB::table('employees')->where('factory_id', $id)->delete();
            $planIds = DB::table('subscriptions')->where('factory_id', $id)->pluck('subscription_plan_id')->all();
            DB::table('subscriptions')->where('factory_id', $id)->delete();
            DB::table('subscription_plans')->whereIn('id', $planIds)
                ->whereNotExists(fn ($q) => $q->from('subscriptions')->whereColumn('subscriptions.subscription_plan_id', 'subscription_plans.id'))->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', [...$userIds, $this->factory->owner_id])->delete();
            DB::table('factories')->where('id', $id)->delete();
            DB::table('users')->whereIn('id', [...$userIds, ...$this->users, $this->factory->owner_id])->delete();
            $this->assertSame(0, DB::table('subscriptions')->where('factory_id', $id)->count());
        }

        parent::tearDown();
    }

    private function account(int $n): array
    {
        return ['first_name' => 'S', 'last_name' => (string) $n, 'phone' => sprintf('+9989022%05d', $n), 'password' => 'Str0ngPass!'];
    }

    public function test_concurrent_creations_cannot_exceed_the_limit(): void
    {
        $this->factory = Factory::factory()->create();
        $this->onPlan($this->factory, ['max_employees' => 1]);
        $this->actAsTenant($this->factory);
        $create = $this->app->make(CreateEmployee::class);

        config(['database.connections.pgsql_second' => config('database.connections.pgsql')]);
        $other = DB::connection('pgsql_second');

        // Session B is creating the last allowed employee: holds the factory row.
        $other->beginTransaction();
        // FOR NO KEY UPDATE conflicts with the action's FOR UPDATE but not with
        // the FOR KEY SHARE of its foreign-key checks: only the lock is tested.
        $other->select('SELECT id FROM factories WHERE id = ? FOR NO KEY UPDATE', [$this->factory->id]);

        // Session A must wait for B instead of counting a stale 0.
        DB::statement("SET lock_timeout = '300ms'");
        try {
            $create->handle($this->factory->owner, $this->account(1), []);
            $this->fail('A creation did not wait for the concurrent one.');
        } catch (QueryException $e) {
            $this->assertSame('55P03', $e->getCode(), 'lock timeout');
        }
        DB::statement('SET lock_timeout = 0');
        $this->assertSame(0, DB::table('employees')->where('factory_id', $this->factory->id)->count());

        // B inserts its employee and commits.
        $userId = $other->table('users')->insertGetId(['name' => 'B', 'first_name' => 'B', 'last_name' => 'B', 'phone' => '+998902299999',
            'password' => 'x', 'role' => 'employee', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        $this->users[] = $userId;
        $other->table('employees')->insert(['factory_id' => $this->factory->id, 'user_id' => $userId, 'status' => 'active', 'created_by' => $this->factory->owner_id, 'created_at' => now(), 'updated_at' => now()]);
        $other->commit();

        // A now counts B's employee and is refused.
        try {
            $create->handle($this->factory->owner, $this->account(2), []);
            $this->fail('The limit was exceeded.');
        } catch (DomainRuleViolation $e) {
            $this->assertSame(DomainRuleViolation::PLAN_LIMIT_REACHED, $e->rule);
        }
        $this->assertSame(1, DB::table('employees')->where('factory_id', $this->factory->id)->count());
        $other->beginTransaction(); // for tearDown's rollBack
    }
}
