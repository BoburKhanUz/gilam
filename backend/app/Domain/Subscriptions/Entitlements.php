<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\PlanFeature;
use App\Enums\SubscriptionState;
use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What a factory may do under its subscription right now
 * (docs/architecture/SUBSCRIPTION_SAAS.md §6–§7). Derived from the latest
 * subscription row and the clock only — the scheduled sync persists the
 * same states but is never needed for access decisions.
 */
final class Entitlements
{
    /**
     * @param  array<string, bool>  $features  flag => included
     * @param  array<string, int|null>  $limits  limit => allowed (null = unlimited)
     */
    private function __construct(
        public readonly SubscriptionState $state,
        public readonly ?Subscription $subscription,
        public readonly ?SubscriptionPlan $plan,
        public readonly array $features,
        public readonly array $limits,
        public readonly ?CarbonImmutable $graceEndsAt,
    ) {}

    public static function resolve(?Subscription $subscription, CarbonInterface $now, int $graceDays): self
    {
        if ($subscription === null) {
            return new self(SubscriptionState::NONE, null, null, self::flags([]), self::limitsOf([]), null);
        }

        $plan = $subscription->plan;
        $values = $plan === null ? [] : (array) $plan->limits;
        $periodEnd = CarbonImmutable::parse($subscription->current_period_ends_at);
        $graceEnd = $subscription->grace_ends_at !== null
            ? CarbonImmutable::parse($subscription->grace_ends_at)
            : $periodEnd->addDays($graceDays);

        $state = match (true) {
            $subscription->status === SubscriptionStatus::CANCELLED => SubscriptionState::CANCELLED,
            $subscription->status === SubscriptionStatus::EXPIRED => SubscriptionState::EXPIRED,
            $now->lessThan($periodEnd) => SubscriptionState::from($subscription->status->value),
            $subscription->cancel_at_period_end => SubscriptionState::CANCELLED,
            $now->lessThan($graceEnd) => SubscriptionState::PAST_DUE,
            default => SubscriptionState::EXPIRED,
        };

        return new self($state, $subscription, $plan, self::flags($values), self::limitsOf($values),
            $state === SubscriptionState::PAST_DUE ? $graceEnd : null);
    }

    public function readOnly(): bool
    {
        return $this->state->isReadOnly();
    }

    /** Included features stay readable after expiry (decision D3); `none` has no plan. */
    public function allows(PlanFeature $feature): bool
    {
        return $this->features[$feature->value] ?? false;
    }

    /** The allowed count, or null for unlimited. */
    public function limit(PlanFeature $feature): ?int
    {
        return $this->limits[$feature->value] ?? null;
    }

    /**
     * What every member's app needs to adapt (organization/context): no
     * prices, no payment data.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $s = $this->subscription;

        return [
            'state' => $this->state->value,
            'read_only' => $this->readOnly(),
            'plan' => $this->plan === null ? null : ['id' => $this->plan->id, 'code' => $this->plan->code, 'name' => $this->plan->name],
            'features' => $this->features,
            'limits' => $this->limits,
            'trial_ends_at' => $s?->trial_ends_at?->toIso8601String(),
            'current_period_ends_at' => $s?->current_period_ends_at?->toIso8601String(),
            'grace_ends_at' => $this->graceEndsAt?->toIso8601String(),
            'cancel_at_period_end' => (bool) ($s?->cancel_at_period_end ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, bool>
     */
    private static function flags(array $values): array
    {
        $flags = [];
        foreach (PlanFeature::flags() as $flag) {
            $flags[$flag->value] = ($values[$flag->value] ?? false) === true;
        }

        return $flags;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, int|null>
     */
    private static function limitsOf(array $values): array
    {
        $limits = [];
        foreach (PlanFeature::limits() as $limit) {
            $limits[$limit->value] = isset($values[$limit->value]) ? (int) $values[$limit->value] : null;
        }

        return $limits;
    }
}
