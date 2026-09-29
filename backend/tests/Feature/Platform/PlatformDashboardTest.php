<?php

namespace Tests\Feature\Platform;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\EmployeeFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsInOrganization;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** GET admin/dashboard (Phase 12, G1; SUPER_ADMIN_WEB.md §9 definitions). */
class PlatformDashboardTest extends TestCase
{
    use ActsInOrganization, BuildsSubscriptions, RefreshDatabase;

    private const URL = '/api/v1/admin/dashboard';

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-15 07:00:00');
        Carbon::setTestNow('2026-10-15 07:00:00');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pay(Subscription $s, int $amount, string $paidAtUtc, bool $withPlan = true): void
    {
        (new SubscriptionPayment)->forceFill([
            'factory_id' => $s->factory_id, 'subscription_id' => $s->id, 'subscription_plan_id' => $withPlan ? $s->subscription_plan_id : null,
            'amount' => $amount, 'method' => PaymentMethod::CASH, 'paid_at' => CarbonImmutable::parse($paidAtUtc, 'UTC'),
            'period_starts_at' => now(), 'period_ends_at' => now()->addMonth(), 'recorded_by' => User::factory()->superAdmin()->create()->id,
        ])->save();
    }

    public function test_states_come_from_each_factorys_latest_term_resolved_like_the_api(): void
    {
        $plan = $this->allFeatures();
        $trial = Factory::factory()->create();
        $active = Factory::factory()->create();
        $grace = Factory::factory()->create();
        $expired = Factory::factory()->create();
        $cancelled = Factory::factory()->create();
        Factory::factory()->withoutSubscription()->create();
        Factory::factory()->suspended()->create();
        Factory::factory()->create()->delete(); // deleted factories never count

        $this->subscribe($trial, $plan, SubscriptionStatus::TRIALING, '+5 days');
        $this->subscribe($active, $plan, SubscriptionStatus::ACTIVE, '+20 days');
        $this->subscribe($grace, $plan, SubscriptionStatus::ACTIVE, '-1 day'); // stored active, clock says past_due
        $this->subscribe($expired, $plan, SubscriptionStatus::TRIALING, '-30 days', '-60 days');
        $this->subscribe($cancelled, $plan, SubscriptionStatus::CANCELLED, '+10 days');
        // Renewed after an expired term: only the newer (active) term counts.
        $renewed = Factory::factory()->create();
        $old = $this->subscribe($renewed, $plan, SubscriptionStatus::EXPIRED, '-30 days', '-60 days');
        $old->replicate()->forceFill(['status' => SubscriptionStatus::ACTIVE, 'current_period_starts_at' => now()->subDay(), 'current_period_ends_at' => now()->addMonth()])->save();

        $d = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL))['dashboard'];

        $this->assertSame(['total' => 8, 'active' => 7, 'suspended' => 1], $d['factories']);
        $this->assertSame(['trialing' => 1, 'active' => 3, 'past_due' => 1, 'expired' => 1, 'cancelled' => 1, 'none' => 1], $d['subscriptions'],
            'active: the active factory, the renewed one (latest term) and the suspended one (its test subscription); the deleted factory never counts');
    }

    public function test_plan_distribution_counts_running_terms_only(): void
    {
        $a = $this->planWith([], ['code' => 'AAA', 'sort_order' => 2]);
        $b = $this->planWith([], ['code' => 'BBB', 'sort_order' => 1]);
        foreach ([[$a, '+5 days'], [$a, '-1 day'], [$b, '+5 days'], [$b, '-40 days']] as [$plan, $ends]) {
            $this->subscribe(Factory::factory()->create(), $plan, SubscriptionStatus::ACTIVE, $ends, '-90 days');
        }

        $plans = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL))['dashboard']['plans'];

        $this->assertSame([['BBB', 1], ['AAA', 2]], array_map(fn ($r) => [$r['plan']['code'], $r['factories']], $plans));
    }

    public function test_period_figures_follow_the_business_timezone_boundaries(): void
    {
        $factory = Factory::factory()->create();
        $s = $this->subscribe($factory, $this->allFeatures(), SubscriptionStatus::ACTIVE, '+20 days');
        $this->pay($s, 100_000, '2026-09-30 18:59:59'); // 30 Sep 23:59:59 in Tashkent
        $this->pay($s, 200_000, '2026-09-30 19:00:00'); // 1 Oct 00:00:00
        $this->pay($s, 50_000, '2026-10-31 18:59:59', withPlan: false); // 31 Oct 23:59:59
        $this->pay($s, 70_000, '2026-10-31 19:00:00'); // 1 Nov

        $october = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL.'?period=month&date=2026-10-01'))['dashboard'];
        $this->assertSame(['amount' => 250_000, 'count' => 2], $october['payments_received']);
        $this->assertSame([['month' => '2026-10', 'amount' => 250_000, 'count' => 2]], $october['payments_by_month']);

        $quarter = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL.'?period=custom&from=2026-09-01&to=2026-11-30'))['dashboard'];
        $this->assertSame([
            ['month' => '2026-09', 'amount' => 100_000, 'count' => 1],
            ['month' => '2026-10', 'amount' => 250_000, 'count' => 2],
            ['month' => '2026-11', 'amount' => 70_000, 'count' => 1],
        ], $quarter['payments_by_month']);
        $this->assertSame(420_000, $quarter['payments_received']['amount']);
        $this->assertSame('month', $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL))['dashboard']['period']['type']);
    }

    public function test_new_subscriptions_cancellations_and_expirations_in_the_period(): void
    {
        $plan = $this->allFeatures();
        $in = $this->subscribe(Factory::factory()->withoutSubscription()->create(), $plan, SubscriptionStatus::ACTIVE, '+20 days');
        DB::table('subscriptions')->where('id', $in->id)->update(['created_at' => '2026-10-10 10:00:00', 'cancelled_at' => '2026-10-11 10:00:00']);
        $out = $this->subscribe(Factory::factory()->withoutSubscription()->create(), $plan, SubscriptionStatus::ACTIVE, '+20 days');
        DB::table('subscriptions')->where('id', $out->id)->update(['created_at' => '2026-09-10 10:00:00', 'cancelled_at' => '2026-09-11 10:00:00']);
        $older = $this->subscribe(Factory::factory()->withoutSubscription()->create(), $plan, SubscriptionStatus::ACTIVE, '+20 days');
        DB::table('subscriptions')->where('id', $older->id)->update(['created_at' => '2026-09-01 10:00:00', 'cancelled_at' => '2026-10-02 10:00:00']);
        $audit = $this->app->make(AuditLogger::class);
        $audit->record(null, AuditAction::SUBSCRIPTION_STATUS_CHANGED, $in, ['from' => 'past_due', 'to' => 'expired'], factoryId: $in->factory_id);
        $audit->record(null, AuditAction::SUBSCRIPTION_STATUS_CHANGED, $in, ['from' => 'active', 'to' => 'past_due'], factoryId: $in->factory_id);

        $d = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL.'?period=month&date=2026-10-01'))['dashboard'];

        $this->assertSame(1, $d['new_subscriptions']);
        $this->assertSame(2, $d['cancellations'], 'cancelled in October, whenever the term was created');
        $this->assertSame(1, $d['expirations']);
    }

    public function test_employees_and_factories_at_their_limit(): void
    {
        $full = Factory::factory()->create();
        $room = Factory::factory()->create();
        $readOnly = Factory::factory()->create();
        $this->onPlan($full, ['max_employees' => 2]);
        $this->onPlan($room, ['max_employees' => 5]);
        $this->expire($readOnly, $this->planWith(['max_employees' => 1]));
        EmployeeFactory::new()->count(2)->for($full)->create();
        EmployeeFactory::new()->for($room)->create();
        EmployeeFactory::new()->for($readOnly)->create();
        EmployeeFactory::new()->for($room)->create()->delete();

        $e = $this->assertApiSuccess($this->asSuperAdmin()->getJson(self::URL))['dashboard']['employees'];

        $this->assertSame(['total' => 4, 'factories_at_limit' => 1], $e);
    }

    public function test_only_the_super_admin_reads_the_dashboard_in_bounded_queries(): void
    {
        foreach (range(1, 6) as $i) {
            $this->onPlan(Factory::factory()->create(), ['max_employees' => 3]);
        }
        $factory = Factory::factory()->create();
        $this->asOwnerOf($factory);
        $this->assertApiError($this->getJson(self::URL), 403);
        $this->assertApiError($this->asEmployeeOf($factory)->getJson(self::URL), 403);
        $this->assertApiError($this->signedInAs(User::factory()->customer()->create())->getJson(self::URL), 403);
        $this->anonymous();
        $this->assertApiError($this->getJson(self::URL), 401);
        $this->assertApiError($this->asSuperAdmin()->getJson(self::URL.'?period=custom&from=2026-10-05&to=2026-10-01'), 422);

        $this->asSuperAdmin();
        $count = 0;
        DB::listen(function () use (&$count) {
            $count++;
        });
        $this->assertApiSuccess($this->getJson(self::URL));
        $this->assertLessThanOrEqual(16, $count);
    }
}
