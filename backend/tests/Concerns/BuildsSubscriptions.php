<?php

namespace Tests\Concerns;

use App\Domain\Subscriptions\ManageSubscriptionPlans;
use App\Enums\SubscriptionStatus;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;

/** Phase 11 fixtures: plans with given features and subscriptions in a given state. */
trait BuildsSubscriptions
{
    /**
     * @param  array<string, bool|int|null>  $features  catalogue keys; the rest default (flags off, unlimited)
     * @param  array<string, mixed>  $attributes
     */
    protected function planWith(array $features, array $attributes = []): SubscriptionPlan
    {
        return SubscriptionPlan::factory()->create(['limits' => ManageSubscriptionPlans::normalize($features), ...$attributes]);
    }

    /** Replaces the factory's subscriptions with one row. */
    protected function subscribe(Factory $factory, SubscriptionPlan $plan, SubscriptionStatus $status, string $ends, string $starts = '-1 month', array $extra = []): Subscription
    {
        // Outside any tenant context left over from an earlier request.
        $this->forgetAuthenticatedUser();
        Subscription::withoutGlobalScopes()->where('factory_id', $factory->id)->delete();

        $subscription = new Subscription;
        $subscription->forceFill([
            'factory_id' => $factory->id,
            'subscription_plan_id' => $plan->id,
            'status' => $status,
            'price' => $plan->price,
            'billing_interval' => $plan->billing_interval,
            'current_period_starts_at' => CarbonImmutable::parse($starts),
            'current_period_ends_at' => CarbonImmutable::parse($ends),
            ...$extra,
        ])->save();

        return $subscription->fresh(['plan']);
    }

    /** The factory's term (and grace) ended: read-only. */
    protected function expire(Factory $factory, ?SubscriptionPlan $plan = null): Subscription
    {
        return $this->subscribe($factory, $plan ?? $this->allFeatures(), SubscriptionStatus::ACTIVE, '-30 days', '-60 days');
    }

    /** The term ended yesterday: in grace, still writable. */
    protected function pastDue(Factory $factory, ?SubscriptionPlan $plan = null): Subscription
    {
        return $this->subscribe($factory, $plan ?? $this->allFeatures(), SubscriptionStatus::ACTIVE, '-1 day', '-1 month');
    }

    /** A running paid term on a plan with exactly these features. */
    protected function onPlan(Factory $factory, array $features): Subscription
    {
        return $this->subscribe($factory, $this->planWith($features), SubscriptionStatus::ACTIVE, '+20 days');
    }

    protected function allFeatures(): SubscriptionPlan
    {
        return $this->planWith(['analytics' => true, 'exports' => true, 'advanced_reports' => true]);
    }
}
