<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Audit\AuditAction;
use App\Domain\DomainRuleViolation;
use App\Domain\Subscriptions\SubscriptionLifecycle;
use App\Enums\BillingInterval;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\AuditLog;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsSubscriptions;
use Tests\TestCase;

/** SubscriptionLifecycle: assign, pay, cancel, sync (SUBSCRIPTION_SAAS.md §7, D1–D3). */
class SubscriptionLifecycleTest extends TestCase
{
    use BuildsSubscriptions, RefreshDatabase;

    private SubscriptionLifecycle $lifecycle;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-10-01 09:00:00');
        Carbon::setTestNow('2026-10-01 09:00:00');
        $this->lifecycle = $this->app->make(SubscriptionLifecycle::class);
        $this->admin = User::factory()->superAdmin()->create();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function bare(): Factory
    {
        return Factory::factory()->withoutSubscription()->create();
    }

    private function payment(int $amount = 199_000): array
    {
        return ['amount' => $amount, 'method' => PaymentMethod::BANK_TRANSFER, 'reference' => 'PP-1'];
    }

    private function clockAt(string $to): void
    {
        CarbonImmutable::setTestNow($to);
        Carbon::setTestNow($to);
    }

    public function test_assigning_a_plan_with_a_trial_starts_the_trial(): void
    {
        $factory = $this->bare();
        $s = $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 14, 'price' => 199_000]));

        $this->assertSame(SubscriptionStatus::TRIALING, $s->status);
        $this->assertSame('2026-10-15 09:00:00', $s->trial_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-15 09:00:00', $s->current_period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(199_000, $s->price);
        $this->assertSame($this->admin->id, $s->created_by);
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_ASSIGNED->value)->where('factory_id', $factory->id)->count());
    }

    public function test_a_plan_without_trial_needs_the_first_payment(): void
    {
        $factory = $this->bare();
        $plan = $this->planWith([], ['trial_days' => 0]);

        try {
            $this->lifecycle->assign($this->admin, $factory, $plan);
            $this->fail('expected a violation');
        } catch (DomainRuleViolation $e) {
            $this->assertSame(SubscriptionLifecycle::PAYMENT_REQUIRED, $e->rule);
        }
        $this->assertSame(0, Subscription::withoutGlobalScopes()->where('factory_id', $factory->id)->count());

        $s = $this->lifecycle->assign($this->admin, $factory, $plan, $this->payment());
        $this->assertSame(SubscriptionStatus::ACTIVE, $s->status);
        $this->assertSame('2026-10-01 09:00:00', $s->current_period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-01 09:00:00', $s->current_period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(1, $s->payments()->count());
    }

    public function test_an_inactive_plan_cannot_be_newly_assigned(): void
    {
        $this->expectExceptionObject(new DomainRuleViolation('This plan is not offered any more.', SubscriptionLifecycle::PLAN_INACTIVE));

        $this->lifecycle->assign($this->admin, $this->bare(), $this->planWith([], ['is_active' => false]));
    }

    public function test_changing_the_plan_keeps_the_term_and_snapshots_the_new_price(): void
    {
        $factory = $this->bare();
        $first = $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 14, 'code' => 'AAA']));
        $pro = $this->planWith(['analytics' => true], ['price' => 399_000, 'billing_interval' => BillingInterval::YEAR, 'code' => 'BBB']);

        $changed = $this->lifecycle->assign($this->admin, $factory, $pro);

        $this->assertSame($first->id, $changed->id);
        $this->assertSame($pro->id, $changed->subscription_plan_id);
        $this->assertSame(399_000, $changed->price);
        $this->assertSame(BillingInterval::YEAR, $changed->billing_interval);
        $this->assertTrue($first->current_period_ends_at->equalTo($changed->current_period_ends_at));
        $this->assertEquals(['from' => 'AAA', 'to' => 'BBB'], AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_CHANGED->value)->sole()->metadata);

        // Same plan again: nothing to change, nothing audited.
        $this->lifecycle->assign($this->admin, $factory, $pro);
        $this->assertSame(1, AuditLog::where('action', AuditAction::SUBSCRIPTION_PLAN_CHANGED->value)->count());
    }

    public function test_the_current_plan_may_be_kept_after_it_was_deactivated(): void
    {
        $factory = $this->bare();
        $plan = $this->planWith([], ['trial_days' => 14]);
        $this->lifecycle->assign($this->admin, $factory, $plan);
        $plan->forceFill(['is_active' => false])->save();

        $this->assertSame($plan->id, $this->lifecycle->assign($this->admin, $factory, $plan)->subscription_plan_id);
    }

    public function test_a_payment_during_a_trial_starts_the_paid_term_when_the_trial_ends(): void
    {
        $factory = $this->bare();
        $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 14]));

        $row = $this->lifecycle->recordPayment($this->admin, $factory, $this->payment());

        $this->assertSame('2026-10-15 09:00:00', $row->period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-15 09:00:00', $row->period_ends_at->format('Y-m-d H:i:s'));
        $s = Subscription::withoutGlobalScopes()->where('factory_id', $factory->id)->sole();
        $this->assertSame(SubscriptionStatus::ACTIVE, $s->status);
        $this->assertSame('2026-11-15 09:00:00', $s->current_period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->admin->id, $row->recorded_by);
        $this->assertSame(PaymentMethod::BANK_TRANSFER, $row->method);
    }

    public function test_a_payment_during_a_paid_term_extends_it(): void
    {
        $factory = $this->bare();
        $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 0]), $this->payment());

        $row = $this->lifecycle->recordPayment($this->admin, $factory, $this->payment());

        $this->assertSame('2026-11-01 09:00:00', $row->period_starts_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 09:00:00', $row->period_ends_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, SubscriptionPayment::count());
        $renewed = AuditLog::where('action', AuditAction::SUBSCRIPTION_RENEWED->value)->where('factory_id', $factory->id)->orderByDesc('id')->first();
        $this->assertNotNull($renewed);
        $this->assertSame($this->admin->id, $renewed->actor_id);
        $this->assertSame('2026-12-01T09:00:00+00:00', $renewed->metadata['period_ends_at']);
        $this->assertSame(2, AuditLog::where('action', AuditAction::SUBSCRIPTION_RENEWED->value)->count());
        $this->assertSame(2, AuditLog::where('action', AuditAction::SUBSCRIPTION_PAYMENT_RECORDED->value)->count());
    }

    public function test_a_late_payment_in_grace_starts_the_term_now(): void
    {
        $factory = $this->bare();
        $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 0]), $this->payment());
        $this->clockAt('2026-11-03 10:00:00'); // 2 days into grace

        $row = $this->lifecycle->recordPayment($this->admin, $factory, $this->payment());

        $this->assertSame('2026-11-03 10:00:00', $row->period_starts_at->format('Y-m-d H:i:s'));
        $s = Subscription::withoutGlobalScopes()->where('factory_id', $factory->id)->sole();
        $this->assertSame(SubscriptionStatus::ACTIVE, $s->status);
        $this->assertNull($s->grace_ends_at);
        // The ended-into-grace transition was persisted and audited before the renewal.
        $this->assertEquals(['from' => 'active', 'to' => 'past_due'], AuditLog::where('action', AuditAction::SUBSCRIPTION_STATUS_CHANGED->value)->sole()->metadata);
    }

    public function test_a_payment_after_expiry_starts_a_new_term_on_the_same_plan(): void
    {
        $factory = $this->bare();
        $plan = $this->planWith([], ['trial_days' => 14]);
        $old = $this->lifecycle->assign($this->admin, $factory, $plan);
        $this->clockAt('2026-11-01 09:00:00'); // trial + 7 grace days are over

        $row = $this->lifecycle->recordPayment($this->admin, $factory, $this->payment());

        $this->assertSame(SubscriptionStatus::EXPIRED, $old->fresh()->status);
        $this->assertNotSame($old->id, $row->subscription_id);
        $new = Subscription::withoutGlobalScopes()->findOrFail($row->subscription_id);
        $this->assertSame(SubscriptionStatus::ACTIVE, $new->status);
        $this->assertSame($plan->id, $new->subscription_plan_id);
        $this->assertSame('2026-12-01 09:00:00', $new->current_period_ends_at->format('Y-m-d H:i:s'));
    }

    public function test_a_payment_without_any_plan_is_refused(): void
    {
        $this->expectExceptionObject(new DomainRuleViolation('Assign a plan before recording a payment.', SubscriptionLifecycle::NO_SUBSCRIPTION));

        $this->lifecycle->recordPayment($this->admin, $this->bare(), $this->payment());
    }

    public function test_cancel_at_period_end_keeps_access_until_the_end_and_a_payment_undoes_it(): void
    {
        $factory = $this->bare();
        $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 0]), $this->payment());

        $s = $this->lifecycle->cancel($this->admin, $factory, immediately: false);
        $this->assertSame(SubscriptionStatus::ACTIVE, $s->status);
        $this->assertTrue($s->cancel_at_period_end);
        $this->assertNotNull($s->cancelled_at);

        $this->lifecycle->recordPayment($this->admin, $factory, $this->payment());
        $this->assertFalse($s->fresh()->cancel_at_period_end);
        $this->assertNull($s->fresh()->cancelled_at);
    }

    public function test_immediate_cancel_ends_the_term_now(): void
    {
        $factory = $this->bare();
        $this->lifecycle->assign($this->admin, $factory, $this->planWith([], ['trial_days' => 14]));

        $s = $this->lifecycle->cancel($this->admin, $factory, immediately: true);

        $this->assertSame(SubscriptionStatus::CANCELLED, $s->status);
        $this->assertSame('2026-10-01 09:00:00', $s->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame(['immediately' => true], AuditLog::where('action', AuditAction::SUBSCRIPTION_CANCELLED->value)->sole()->metadata);

        $this->expectExceptionObject(new DomainRuleViolation('The factory has no current subscription.', SubscriptionLifecycle::NO_LIVE_SUBSCRIPTION));
        $this->lifecycle->cancel($this->admin, $factory, immediately: true);
    }

    public function test_sync_persists_what_the_clock_says_once_and_audits_each_change(): void
    {
        $inGrace = $this->bare();
        $ended = $this->bare();
        $cancelled = $this->bare();
        $running = $this->bare();
        $plan = $this->allFeatures();
        $this->subscribe($inGrace, $plan, SubscriptionStatus::ACTIVE, '2026-09-30 09:00:00');
        $this->subscribe($ended, $plan, SubscriptionStatus::TRIALING, '2026-09-20 09:00:00');
        $this->subscribe($cancelled, $plan, SubscriptionStatus::ACTIVE, '2026-09-30 09:00:00', extra: ['cancel_at_period_end' => true]);
        $this->subscribe($running, $plan, SubscriptionStatus::ACTIVE, '2026-10-02 09:00:00');

        $this->assertSame(3, $this->lifecycle->sync());
        $this->assertSame(0, $this->lifecycle->sync());

        $g = Subscription::withoutGlobalScopes()->where('factory_id', $inGrace->id)->sole();
        $this->assertSame(SubscriptionStatus::PAST_DUE, $g->status);
        $this->assertSame('2026-10-07 09:00:00', $g->grace_ends_at->format('Y-m-d H:i:s'));
        $e = Subscription::withoutGlobalScopes()->where('factory_id', $ended->id)->sole();
        $this->assertSame(SubscriptionStatus::EXPIRED, $e->status);
        $this->assertSame('2026-09-27 09:00:00', $e->ended_at->format('Y-m-d H:i:s'));
        $c = Subscription::withoutGlobalScopes()->where('factory_id', $cancelled->id)->sole();
        $this->assertSame(SubscriptionStatus::CANCELLED, $c->status);
        $this->assertSame('2026-09-30 09:00:00', $c->ended_at->format('Y-m-d H:i:s'));
        $this->assertSame(SubscriptionStatus::ACTIVE, Subscription::withoutGlobalScopes()->where('factory_id', $running->id)->sole()->status);

        $logs = AuditLog::where('action', AuditAction::SUBSCRIPTION_STATUS_CHANGED->value)->get();
        $this->assertCount(3, $logs);
        $this->assertTrue($logs->every(fn (AuditLog $l) => $l->actor_id === null));

        // Grace over: past_due → expired, with the stored grace end (and the
        // term that ran until 10-02 is now in its grace).
        $this->clockAt('2026-10-07 09:00:00');
        $this->assertSame(2, $this->lifecycle->sync());
        $this->assertSame(SubscriptionStatus::EXPIRED, $g->fresh()->status);
        $this->assertSame('2026-10-07 09:00:00', $g->fresh()->ended_at->format('Y-m-d H:i:s'));
    }

    public function test_the_sync_command_is_scheduled_hourly(): void
    {
        $this->artisan('subscriptions:sync')->expectsOutput('Subscriptions updated: 0')->assertSuccessful();

        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'subscriptions:sync'));
        $this->assertNotNull($event);
        $this->assertSame('0 * * * *', $event->expression);
    }

    public function test_year_and_month_end_terms_do_not_overflow(): void
    {
        $this->assertSame('2027-02-28', SubscriptionLifecycle::addInterval(CarbonImmutable::parse('2027-01-31'), BillingInterval::MONTH)->toDateString());
        $this->assertSame('2029-02-28', SubscriptionLifecycle::addInterval(CarbonImmutable::parse('2028-02-29'), BillingInterval::YEAR)->toDateString());
    }
}
