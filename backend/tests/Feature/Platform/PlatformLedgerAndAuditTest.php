<?php

namespace Tests\Feature\Platform;

use App\Domain\Audit\AuditAction;
use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\FactoryCustomerFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** Phase 12 G2–G6: payments ledger, platform audit log, admin token TTL, plan snapshot, plan filter. */
class PlatformLedgerAndAuditTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, RefreshDatabase;

    // G5 ────────────────────────────────────────────────────────────────

    public function test_a_payment_records_the_plan_in_force_and_keeps_it_after_a_plan_change(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $factory = Factory::factory()->withoutSubscription()->create();
        $starter = $this->planWith([], ['code' => 'STARTER_T', 'trial_days' => 0]);
        $pro = $this->planWith([], ['code' => 'PRO_T']);
        $lifecycle = $this->app->make(SubscriptionLifecycle::class);

        $lifecycle->assign($admin, $factory, $starter, ['amount' => 99_000, 'method' => PaymentMethod::CASH]);
        $lifecycle->assign($admin, $factory, $pro);
        $second = $lifecycle->recordPayment($admin, $factory, ['amount' => 399_000, 'method' => PaymentMethod::CARD]);

        $rows = SubscriptionPayment::query()->orderBy('id')->pluck('subscription_plan_id')->all();
        $this->assertSame([$starter->id, $pro->id], $rows);
        $this->assertSame($pro->id, $second->subscription_plan_id);
    }

    // G2 ────────────────────────────────────────────────────────────────

    private function payment(Factory $factory, int $amount, string $paidAt, ?int $planId, PaymentMethod $method = PaymentMethod::CASH): SubscriptionPayment
    {
        $s = $factory->subscriptions()->withoutGlobalScopes()->latest('id')->first();
        $p = new SubscriptionPayment;
        $p->forceFill([
            'factory_id' => $factory->id, 'subscription_id' => $s->id, 'subscription_plan_id' => $planId, 'amount' => $amount,
            'method' => $method, 'paid_at' => CarbonImmutable::parse($paidAt, 'UTC'), 'period_starts_at' => now(), 'period_ends_at' => now()->addMonth(),
            'recorded_by' => User::factory()->superAdmin()->create(['name' => 'Recorder'])->id, 'notes' => 'Bank slip 17',
        ])->save();

        return $p;
    }

    public function test_the_ledger_lists_every_factory_with_totals_and_filters(): void
    {
        $a = Factory::factory()->create(['display_name' => 'Alpha']);
        $b = Factory::factory()->create(['display_name' => 'Beta']);
        $plan = $this->allFeatures();
        $this->subscribe($a, $plan, SubscriptionStatus::ACTIVE, '+20 days');
        $this->subscribe($b, $plan, SubscriptionStatus::ACTIVE, '+20 days');
        $this->payment($a, 100_000, '2026-09-30 18:59:59', $plan->id); // 30 Sep Tashkent
        $this->payment($a, 200_000, '2026-09-30 19:00:00', $plan->id, PaymentMethod::CARD); // 1 Oct
        $this->payment($b, 50_000, '2026-10-05 10:00:00', null); // plan not recorded

        $all = $this->assertApiSuccess($this->asSuperAdmin()->getJson('/api/v1/admin/subscription-payments'));
        $this->assertSame([50_000, 200_000, 100_000], array_column($all['items'], 'amount'));
        $this->assertSame(['id' => $b->id, 'display_name' => 'Beta'], $all['items'][0]['factory']);
        $this->assertNull($all['items'][0]['plan']);
        $this->assertFalse($all['items'][0]['plan_recorded']);
        $this->assertTrue($all['items'][1]['plan_recorded']);
        $this->assertSame('Recorder', $all['items'][1]['recorded_by_name']);
        $this->assertSame(350_000, $all['totals']['amount']);
        $this->assertSame(3, $all['totals']['count']);
        $this->assertEqualsCanonicalizing([[$plan->id, 300_000], [null, 50_000]],
            array_map(fn ($r) => [$r['plan']['id'] ?? null, $r['amount']], $all['totals']['by_plan']));
        $this->assertNull($all['period']);

        $october = $this->assertApiSuccess($this->getJson('/api/v1/admin/subscription-payments?period=month&date=2026-10-01'));
        $this->assertSame([50_000, 200_000], array_column($october['items'], 'amount'));
        $this->assertSame(250_000, $october['totals']['amount']);

        $this->assertSame([100_000, 200_000], array_reverse(array_column($this->assertApiSuccess($this->getJson("/api/v1/admin/subscription-payments?factory_id={$a->id}"))['items'], 'amount')));
        $this->assertSame([50_000], array_column($this->assertApiSuccess($this->getJson('/api/v1/admin/subscription-payments?plan_id=none'))['items'], 'amount'));
        $this->assertSame([200_000, 100_000], array_column($this->assertApiSuccess($this->getJson("/api/v1/admin/subscription-payments?plan_id={$plan->id}"))['items'], 'amount'));
        $this->assertSame([200_000], array_column($this->assertApiSuccess($this->getJson('/api/v1/admin/subscription-payments?method=card'))['items'], 'amount'));

        foreach (['plan_id=999999', 'plan_id=abc', 'factory_id=999999', 'method=crypto', 'per_page=101'] as $bad) {
            $this->assertApiError($this->getJson('/api/v1/admin/subscription-payments?'.$bad), 422);
        }
    }

    // G3 ────────────────────────────────────────────────────────────────

    public function test_the_platform_audit_log_withholds_factory_internal_details(): void
    {
        $factory = Factory::factory()->create(['display_name' => 'Toza']);
        $this->asOwnerOf($factory)->postJson('/api/v1/organization/customers', ['name' => 'Aziza Secret', 'phone' => '+998901234567'])->assertCreated();
        $admin = User::factory()->superAdmin()->create(['name' => 'Platform Admin']);
        $this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$factory->id}/suspend", ['reason' => 'Unpaid invoice'])->assertOk();

        $items = $this->assertApiSuccess($this->signedInAs($admin)->getJson('/api/v1/admin/audit-logs'))['items'];
        $body = json_encode($items);

        $customer = collect($items)->firstWhere('action', AuditAction::CUSTOMER_CREATED->value);
        $this->assertSame('factory', $customer['scope']);
        $this->assertTrue($customer['details_withheld']);
        $this->assertNull($customer['metadata']);
        $this->assertNull($customer['actor']['name']);
        $this->assertSame('factory_owner', $customer['actor']['role']);
        $this->assertSame(['id' => $factory->id, 'display_name' => 'Toza'], $customer['factory']);
        $this->assertStringNotContainsString('Aziza', $body);
        $this->assertStringNotContainsString('901234567', $body);

        $suspended = collect($items)->firstWhere('action', AuditAction::FACTORY_SUSPENDED->value);
        $this->assertSame('platform', $suspended['scope']);
        $this->assertFalse($suspended['details_withheld']);
        $this->assertSame('Unpaid invoice', $suspended['metadata']['reason']);
        $this->assertSame('Platform Admin', $suspended['actor']['name']);
    }

    public function test_audit_log_filters_by_scope_action_factory_actor_and_period(): void
    {
        $a = Factory::factory()->create();
        $b = Factory::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $plan = $this->planWith([]);
        $this->signedInAs($admin)->postJson("/api/v1/admin/subscription-plans/{$plan->id}/deactivate")->assertOk();
        $this->signedInAs($admin)->postJson("/api/v1/admin/factories/{$a->id}/suspend", ['reason' => 'Check'])->assertOk();
        FactoryCustomerFactory::new()->for($b)->create();
        $this->asOwnerOf($b)->postJson('/api/v1/organization/customers', ['name' => 'Xo Y', 'phone' => '+998901234568'])->assertCreated();

        $get = fn (string $q) => $this->assertApiSuccess($this->signedInAs($admin)->getJson('/api/v1/admin/audit-logs?'.$q));

        $platform = $get('scope=platform');
        $this->assertNotEmpty($platform['items']);
        $this->assertTrue(collect($platform['items'])->every(fn ($i) => $i['scope'] === 'platform'));
        $this->assertContains(AuditAction::SUBSCRIPTION_PLAN_DEACTIVATED->value, array_column($platform['items'], 'action'));
        $this->assertTrue(collect($get('scope=factory')['items'])->every(fn ($i) => $i['scope'] === 'factory'));
        $this->assertSame([AuditAction::FACTORY_SUSPENDED->value], array_column($get('action=factory.suspended')['items'], 'action'));
        $this->assertTrue(collect($get("factory_id={$b->id}")['items'])->every(fn ($i) => $i['factory']['id'] === $b->id));
        $this->assertTrue(collect($get("actor_id={$admin->id}")['items'])->every(fn ($i) => $i['actor']['id'] === $admin->id));
        $this->assertCount(2, $get("actor_id={$admin->id}")['items']);
        $this->assertSame([], $get('period=custom&from=2020-01-01&to=2020-01-31')['items']);
        $actions = $get('per_page=1')['actions'];
        $this->assertContains(['action' => 'subscription_payment.recorded', 'scope' => 'platform'], $actions);
        $this->assertContains(['action' => 'customer.profile_updated', 'scope' => 'factory'], $actions);
        foreach (['scope=all', 'action=made.up', 'per_page=0'] as $bad) {
            $this->assertApiError($this->signedInAs($admin)->getJson('/api/v1/admin/audit-logs?'.$bad), 422);
        }
    }

    // G4 ────────────────────────────────────────────────────────────────

    public function test_super_admin_tokens_live_eight_hours_and_others_thirty_days(): void
    {
        $admin = User::factory()->superAdmin()->create(['email' => 'root@example.com', 'password' => 'Str0ngPass!9x']);
        $owner = Factory::factory()->create()->owner;
        $owner->forceFill(['password' => 'Str0ngPass!9x'])->save();

        $a = $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => 'root@example.com', 'password' => 'Str0ngPass!9x']));
        $o = $this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => $owner->phone, 'password' => 'Str0ngPass!9x']));

        $hours = fn (array $d) => round(now()->diffInMinutes(CarbonImmutable::parse($d['token']['expires_at'])) / 60);
        $this->assertEquals(8, $hours($a));
        $this->assertEquals(24 * 30, $hours($o));

        config(['platform.auth.admin_token_ttl_minutes' => 60]);
        $this->assertEquals(1, $hours($this->assertApiSuccess($this->postJson('/api/v1/auth/login', ['login' => 'root@example.com', 'password' => 'Str0ngPass!9x']))));
    }

    // G6 + catalogue ────────────────────────────────────────────────────

    public function test_factories_filter_by_their_current_plan_and_plans_list_the_catalogue(): void
    {
        $gold = $this->planWith([], ['code' => 'GOLD']);
        $silver = $this->planWith([], ['code' => 'SILVER']);
        $on = Factory::factory()->create();
        $moved = Factory::factory()->create();
        $none = Factory::factory()->withoutSubscription()->create();
        $this->subscribe($on, $gold, SubscriptionStatus::ACTIVE, '+10 days');
        $this->subscribe($moved, $gold, SubscriptionStatus::EXPIRED, '-10 days', '-40 days');
        (new Subscription)->forceFill([
            'factory_id' => $moved->id, 'subscription_plan_id' => $silver->id, 'status' => SubscriptionStatus::ACTIVE, 'price' => 1,
            'billing_interval' => 'month', 'current_period_starts_at' => now(), 'current_period_ends_at' => now()->addMonth(),
        ])->save();

        $ids = fn (string $q) => array_column($this->assertApiSuccess($this->asSuperAdmin()->getJson('/api/v1/admin/factories?'.$q))['items'], 'id');
        $this->assertSame([$on->id], $ids("plan_id={$gold->id}"));
        $this->assertSame([$moved->id], $ids("plan_id={$silver->id}"));
        $this->assertNotContains($none->id, $ids("plan_id={$gold->id}"));
        $this->assertApiError($this->getJson('/api/v1/admin/factories?plan_id=999999'), 422);

        $catalogue = $this->assertApiSuccess($this->getJson('/api/v1/admin/subscription-plans'))['features_catalogue'];
        $this->assertSame([
            ['key' => 'analytics', 'type' => 'flag'], ['key' => 'exports', 'type' => 'flag'],
            ['key' => 'advanced_reports', 'type' => 'flag'], ['key' => 'max_employees', 'type' => 'limit'],
        ], $catalogue);
    }

    public function test_new_platform_endpoints_refuse_every_other_role(): void
    {
        $factory = Factory::factory()->create();
        $before = DB::table('audit_logs')->count();
        foreach (['/api/v1/admin/subscription-payments', '/api/v1/admin/audit-logs', '/api/v1/admin/dashboard'] as $url) {
            $this->assertApiError($this->asOwnerOf($factory)->getJson($url), 403);
            $this->assertApiError($this->asEmployeeOf($factory)->getJson($url), 403);
            $this->assertApiError($this->signedInAs(User::factory()->customer()->create())->getJson($url), 403);
            $this->anonymous();
            $this->assertApiError($this->getJson($url), 401);
        }
        foreach (['/api/v1/admin/subscription-payments', '/api/v1/admin/audit-logs', '/api/v1/admin/dashboard'] as $url) {
            $this->assertApiSuccess($this->asSuperAdmin()->getJson($url));
        }
        // Read-only views: refused or allowed, nothing is written.
        $this->assertSame($before, DB::table('audit_logs')->count());
    }
}
