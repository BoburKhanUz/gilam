<?php

namespace Tests\Feature\Subscriptions;

use App\Domain\Subscriptions\Entitlements;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionState;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/** State resolution from the dates alone (SUBSCRIPTION_SAAS.md §7) — no database. */
class EntitlementsTest extends TestCase
{
    private const END = '2026-10-10 12:00:00';

    private function row(SubscriptionStatus $status, array $extra = [], array $limits = ['analytics' => true, 'max_employees' => 3]): Subscription
    {
        $plan = new SubscriptionPlan(['code' => 'X', 'name' => 'X', 'limits' => $limits]);
        $plan->id = 7;
        $s = new Subscription;
        $s->forceFill(['status' => $status, 'current_period_ends_at' => CarbonImmutable::parse(self::END, 'UTC'), 'cancel_at_period_end' => false, ...$extra]);
        $s->setRelation('plan', $plan);

        return $s;
    }

    private function at(Subscription $s, string $when, int $grace = 7): Entitlements
    {
        return Entitlements::resolve($s, CarbonImmutable::parse($when, 'UTC'), $grace);
    }

    public function test_no_subscription_is_none_and_read_only_with_nothing_included(): void
    {
        $e = Entitlements::resolve(null, CarbonImmutable::now(), 7);

        $this->assertSame(SubscriptionState::NONE, $e->state);
        $this->assertTrue($e->readOnly());
        $this->assertFalse($e->allows(PlanFeature::ANALYTICS));
        $this->assertFalse($e->allows(PlanFeature::EXPORTS));
        $this->assertNull($e->summary()['plan']);
    }

    public function test_a_running_term_keeps_its_stored_state_until_the_exact_end(): void
    {
        foreach ([SubscriptionStatus::TRIALING, SubscriptionStatus::ACTIVE, SubscriptionStatus::PAST_DUE] as $status) {
            $e = $this->at($this->row($status), '2026-10-10 11:59:59');
            $this->assertSame($status->value, $e->state->value);
            $this->assertFalse($e->readOnly());
        }
    }

    public function test_at_the_end_the_grace_period_begins_and_lasts_exactly_the_grace_days(): void
    {
        $s = $this->row(SubscriptionStatus::ACTIVE);

        $this->assertSame(SubscriptionState::PAST_DUE, $this->at($s, self::END)->state);
        $this->assertFalse($this->at($s, self::END)->readOnly());
        $this->assertSame('2026-10-17T12:00:00+00:00', $this->at($s, self::END)->summary()['grace_ends_at']);
        $this->assertSame(SubscriptionState::PAST_DUE, $this->at($s, '2026-10-17 11:59:59')->state);
        $this->assertSame(SubscriptionState::EXPIRED, $this->at($s, '2026-10-17 12:00:00')->state);
        $this->assertTrue($this->at($s, '2026-10-17 12:00:00')->readOnly());
    }

    public function test_grace_days_are_configurable_and_zero_means_read_only_at_the_end(): void
    {
        $s = $this->row(SubscriptionStatus::TRIALING);

        $this->assertSame(SubscriptionState::EXPIRED, $this->at($s, self::END, grace: 0)->state);
        $this->assertSame(SubscriptionState::PAST_DUE, $this->at($s, '2026-10-12 11:00:00', grace: 2)->state);
        $this->assertSame(SubscriptionState::EXPIRED, $this->at($s, '2026-10-12 12:00:00', grace: 2)->state);
    }

    public function test_a_stored_grace_end_wins_over_the_configured_days(): void
    {
        $s = $this->row(SubscriptionStatus::PAST_DUE, ['grace_ends_at' => CarbonImmutable::parse('2026-10-11 12:00:00', 'UTC')]);

        $this->assertSame(SubscriptionState::PAST_DUE, $this->at($s, '2026-10-11 11:59:59')->state);
        $this->assertSame(SubscriptionState::EXPIRED, $this->at($s, '2026-10-11 12:00:00')->state);
    }

    public function test_cancel_at_period_end_ends_without_grace(): void
    {
        $s = $this->row(SubscriptionStatus::ACTIVE, ['cancel_at_period_end' => true]);

        $this->assertSame(SubscriptionState::ACTIVE, $this->at($s, '2026-10-10 11:59:59')->state);
        $this->assertSame(SubscriptionState::CANCELLED, $this->at($s, self::END)->state);
        $this->assertTrue($this->at($s, self::END)->readOnly());
    }

    public function test_stored_cancelled_and_expired_are_final_whatever_the_dates(): void
    {
        foreach (['2026-01-01', '2026-10-11', '2027-01-01'] as $when) { // before, in what would be grace, after
            $this->assertSame(SubscriptionState::CANCELLED, $this->at($this->row(SubscriptionStatus::CANCELLED), $when)->state, $when);
            $this->assertSame(SubscriptionState::EXPIRED, $this->at($this->row(SubscriptionStatus::EXPIRED), $when)->state, $when);
        }
    }

    public function test_features_come_only_from_true_flags_and_limits_are_integers_or_unlimited(): void
    {
        $e = $this->at($this->row(SubscriptionStatus::ACTIVE, limits: ['analytics' => true, 'exports' => 'yes', 'advanced_reports' => 1, 'max_employees' => '4']), '2026-10-01');

        $this->assertTrue($e->allows(PlanFeature::ANALYTICS));
        $this->assertFalse($e->allows(PlanFeature::EXPORTS));
        $this->assertFalse($e->allows(PlanFeature::ADVANCED_REPORTS));
        $this->assertSame(4, $e->limit(PlanFeature::MAX_EMPLOYEES));

        $unlimited = $this->at($this->row(SubscriptionStatus::ACTIVE, limits: []), '2026-10-01');
        $this->assertNull($unlimited->limit(PlanFeature::MAX_EMPLOYEES));
        $this->assertSame(0, $this->at($this->row(SubscriptionStatus::ACTIVE, limits: ['max_employees' => 0]), '2026-10-01')->limit(PlanFeature::MAX_EMPLOYEES));
    }

    public function test_expired_keeps_the_plan_features_readable(): void
    {
        $e = $this->at($this->row(SubscriptionStatus::EXPIRED), '2026-12-01');

        $this->assertTrue($e->readOnly());
        $this->assertTrue($e->allows(PlanFeature::ANALYTICS));
    }

    public function test_summary_exposes_no_price(): void
    {
        $summary = $this->at($this->row(SubscriptionStatus::ACTIVE, ['price' => 199_000]), '2026-10-01')->summary();

        $this->assertSame(['state', 'read_only', 'plan', 'features', 'limits', 'trial_ends_at', 'current_period_ends_at', 'grace_ends_at', 'cancel_at_period_end'], array_keys($summary));
        $this->assertSame(['id' => 7, 'code' => 'X', 'name' => 'X'], $summary['plan']);
        $this->assertSame(['analytics' => true, 'exports' => false, 'advanced_reports' => false], $summary['features']);
        $this->assertSame(['max_employees' => 3], $summary['limits']);
        $this->assertNull($summary['grace_ends_at']);
    }
}
