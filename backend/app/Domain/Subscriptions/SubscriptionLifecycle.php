<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\BillingInterval;
use App\Enums\PaymentMethod;
use App\Enums\SubscriptionState;
use App\Enums\SubscriptionStatus;
use App\Events\Notifications\SubscriptionPaymentRecorded;
use App\Models\Factory;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a factory's subscription (SUBSCRIPTION_SAAS.md §7).
 * Performed by the Super Admin (or the hourly sync); each runs in one
 * transaction with the factory row locked, so concurrent changes are
 * serialized and the one-live-subscription index is never raced. No money
 * is collected here (decision D3): a payment is recorded after it arrived.
 */
final class SubscriptionLifecycle
{
    public const PAYMENT_REQUIRED = 'subscription_payment_required';

    public const PLAN_INACTIVE = 'subscription_plan_inactive';

    public const NO_SUBSCRIPTION = 'no_subscription';

    public const NO_LIVE_SUBSCRIPTION = 'no_live_subscription';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Assigns (or changes) the factory's plan. With no live term: a plan
     * with a trial starts one; a plan without a trial needs the first
     * payment in the same request (D1). A live term keeps its dates and
     * takes the new plan (price snapshot updated; no proration).
     *
     * @param  array{amount: int, method: PaymentMethod, reference?: string|null, paid_at?: CarbonImmutable|null, notes?: string|null}|null  $payment
     */
    public function assign(User $admin, Factory $factory, SubscriptionPlan $plan, ?array $payment = null): Subscription
    {
        return DB::transaction(function () use ($admin, $factory, $plan, $payment) {
            $this->lock($factory);
            $now = CarbonImmutable::now();
            $current = $this->liveOrEnd($factory, $now);

            if (! $plan->is_active && $current?->subscription_plan_id !== $plan->id) {
                throw new DomainRuleViolation('This plan is not offered any more.', self::PLAN_INACTIVE);
            }

            if ($current !== null) {
                if ($current->subscription_plan_id !== $plan->id) {
                    $from = $current->plan;
                    $current->forceFill([
                        'subscription_plan_id' => $plan->id,
                        'price' => $plan->price,
                        'billing_interval' => $plan->billing_interval,
                    ])->save();
                    $this->audit->record($admin, AuditAction::SUBSCRIPTION_PLAN_CHANGED, $current,
                        ['from' => $from?->code, 'to' => $plan->code], factoryId: $factory->id);
                }
                $subscription = $current;
            } else {
                if ($plan->trial_days === 0 && $payment === null) {
                    throw new DomainRuleViolation('This plan has no trial: record the first payment with the assignment.', self::PAYMENT_REQUIRED);
                }

                $subscription = new Subscription;
                $trial = $plan->trial_days > 0;
                $subscription->forceFill([
                    'factory_id' => $factory->id,
                    'subscription_plan_id' => $plan->id,
                    'status' => $trial ? SubscriptionStatus::TRIALING : SubscriptionStatus::ACTIVE,
                    'price' => $plan->price,
                    'billing_interval' => $plan->billing_interval,
                    'trial_ends_at' => $trial ? $now->addDays($plan->trial_days) : null,
                    'current_period_starts_at' => $now,
                    // Without a trial the first payment sets the real term below.
                    'current_period_ends_at' => $trial ? $now->addDays($plan->trial_days) : $now->addSecond(),
                    'created_by' => $admin->id,
                ])->save();
                $this->audit->record($admin, AuditAction::SUBSCRIPTION_ASSIGNED, $subscription,
                    ['plan' => $plan->code, 'trial_days' => $plan->trial_days], factoryId: $factory->id);
            }

            if ($payment !== null) {
                $this->pay($admin, $factory, $subscription->fresh(['plan']), $payment, $now);
            }

            return $subscription->fresh(['plan']);
        });
    }

    /**
     * Records money that arrived for the subscription and renews it: the
     * paid term starts at the end of an unexpired term, otherwise now.
     *
     * @param  array{amount: int, method: PaymentMethod, reference?: string|null, paid_at?: CarbonImmutable|null, notes?: string|null}  $payment
     */
    public function recordPayment(User $admin, Factory $factory, array $payment): SubscriptionPayment
    {
        return DB::transaction(function () use ($admin, $factory, $payment) {
            $this->lock($factory);
            $now = CarbonImmutable::now();
            $subscription = $this->liveOrEnd($factory, $now);

            if ($subscription === null) {
                $last = SubscriptionEntitlements::latest($factory->id);
                if ($last === null) {
                    throw new DomainRuleViolation('Assign a plan before recording a payment.', self::NO_SUBSCRIPTION);
                }
                // The term ended: a payment starts a new one on the same plan.
                $subscription = new Subscription;
                $subscription->forceFill([
                    'factory_id' => $factory->id,
                    'subscription_plan_id' => $last->subscription_plan_id,
                    'status' => SubscriptionStatus::ACTIVE,
                    'price' => $last->price,
                    'billing_interval' => $last->billing_interval,
                    'current_period_starts_at' => $now,
                    'current_period_ends_at' => $now->addSecond(),
                    'created_by' => $admin->id,
                ])->save();
            }

            return $this->pay($admin, $factory, $subscription->fresh(['plan']), $payment, $now);
        });
    }

    /** At the end of the current term (default) or immediately. */
    public function cancel(User $admin, Factory $factory, bool $immediately): Subscription
    {
        return DB::transaction(function () use ($admin, $factory, $immediately) {
            $this->lock($factory);
            $now = CarbonImmutable::now();
            $subscription = $this->liveOrEnd($factory, $now)
                ?? throw new DomainRuleViolation('The factory has no current subscription.', self::NO_LIVE_SUBSCRIPTION);

            $subscription->forceFill($immediately
                ? ['status' => SubscriptionStatus::CANCELLED, 'cancelled_at' => $now, 'ended_at' => $now]
                : ['cancel_at_period_end' => true, 'cancelled_at' => $now])->save();
            $this->audit->record($admin, AuditAction::SUBSCRIPTION_CANCELLED, $subscription,
                ['immediately' => $immediately], factoryId: $factory->id);

            return $subscription->fresh(['plan']);
        });
    }

    /**
     * Persists what the clock already says for live terms that reached their
     * end (past_due / expired / cancelled) and audits each change. Idempotent;
     * access never waits for it. Returns the number of changed rows.
     */
    public function sync(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $changed = 0;

        Subscription::withoutGlobalScopes()
            ->whereIn('status', SubscriptionStatus::live())
            ->where('current_period_ends_at', '<=', $now)
            ->orderBy('id')
            ->pluck('factory_id')
            ->each(function (int $factoryId) use ($now, &$changed) {
                DB::transaction(function () use ($factoryId, $now, &$changed) {
                    $this->lock(Factory::withoutGlobalScopes()->withTrashed()->findOrFail($factoryId));
                    $subscription = Subscription::withoutGlobalScopes()->with('plan')->where('factory_id', $factoryId)
                        ->whereIn('status', SubscriptionStatus::live())->first();
                    if ($subscription !== null && $this->persist($subscription, $now)) {
                        $changed++;
                    }
                });
            });

        return $changed;
    }

    /** The live term if it is still live by the clock; an ended one is persisted as ended first. */
    private function liveOrEnd(Factory $factory, CarbonImmutable $now): ?Subscription
    {
        $live = Subscription::withoutGlobalScopes()->with('plan')->where('factory_id', $factory->id)
            ->whereIn('status', SubscriptionStatus::live())->first();

        if ($live === null) {
            return null;
        }

        $this->persist($live, $now);

        return in_array($live->status, [SubscriptionStatus::CANCELLED, SubscriptionStatus::EXPIRED], true) ? null : $live;
    }

    /** Writes the clock's state onto a live row; true when it changed. */
    private function persist(Subscription $subscription, CarbonImmutable $now): bool
    {
        $entitlements = Entitlements::resolve($subscription, $now, SubscriptionEntitlements::graceDays());
        $from = $subscription->status;
        $periodEnd = CarbonImmutable::parse($subscription->current_period_ends_at);

        $changes = match ($entitlements->state) {
            SubscriptionState::PAST_DUE => $from === SubscriptionStatus::PAST_DUE ? [] : [
                'status' => SubscriptionStatus::PAST_DUE,
                'grace_ends_at' => $periodEnd->addDays(SubscriptionEntitlements::graceDays()),
            ],
            SubscriptionState::EXPIRED => [
                'status' => SubscriptionStatus::EXPIRED,
                'ended_at' => $subscription->grace_ends_at ?? $periodEnd->addDays(SubscriptionEntitlements::graceDays()),
            ],
            SubscriptionState::CANCELLED => ['status' => SubscriptionStatus::CANCELLED, 'ended_at' => $periodEnd],
            default => [],
        };

        if ($changes === []) {
            return false;
        }

        $subscription->forceFill($changes)->save();
        $this->audit->record(null, AuditAction::SUBSCRIPTION_STATUS_CHANGED, $subscription,
            ['from' => $from->value, 'to' => $subscription->status->value], factoryId: $subscription->factory_id);

        return true;
    }

    /**
     * @param  array{amount: int, method: PaymentMethod, reference?: string|null, paid_at?: CarbonImmutable|null, notes?: string|null}  $payment
     */
    private function pay(User $admin, Factory $factory, Subscription $subscription, array $payment, CarbonImmutable $now): SubscriptionPayment
    {
        $currentEnd = CarbonImmutable::parse($subscription->current_period_ends_at);
        $running = $currentEnd->greaterThan($now);
        // A running trial is kept and a running paid term is extended; a late
        // payment (past due) or a first payment starts the term now.
        $start = match (true) {
            $running && $subscription->status === SubscriptionStatus::TRIALING => $currentEnd,
            $running && $subscription->status === SubscriptionStatus::ACTIVE && $subscription->payments()->exists() => $currentEnd,
            default => $now,
        };
        $end = self::addInterval($start, $subscription->billing_interval);

        $subscription->forceFill([
            'status' => SubscriptionStatus::ACTIVE,
            'current_period_starts_at' => $start,
            'current_period_ends_at' => $end,
            'grace_ends_at' => null,
            'cancel_at_period_end' => false,
            'cancelled_at' => null,
        ])->save();

        $row = new SubscriptionPayment;
        $row->forceFill([
            'factory_id' => $factory->id,
            'subscription_id' => $subscription->id,
            // The plan in force now (Phase 12, D4) — a later plan change must not re-attribute it.
            'subscription_plan_id' => $subscription->subscription_plan_id,
            'amount' => $payment['amount'],
            'method' => $payment['method'],
            'reference' => $payment['reference'] ?? null,
            'paid_at' => $payment['paid_at'] ?? $now,
            'period_starts_at' => $start,
            'period_ends_at' => $end,
            'recorded_by' => $admin->id,
            'notes' => $payment['notes'] ?? null,
        ])->save();

        $this->audit->record($admin, AuditAction::SUBSCRIPTION_PAYMENT_RECORDED, $row,
            ['amount' => $row->amount, 'method' => $row->method->value, 'subscription_id' => $subscription->id], factoryId: $factory->id);
        $this->audit->record($admin, AuditAction::SUBSCRIPTION_RENEWED, $subscription,
            ['period_starts_at' => $start->toIso8601String(), 'period_ends_at' => $end->toIso8601String()], factoryId: $factory->id);
        SubscriptionPaymentRecorded::dispatch($row->id);

        return $row;
    }

    public static function addInterval(CarbonImmutable $start, BillingInterval $interval): CarbonImmutable
    {
        return $interval === BillingInterval::YEAR ? $start->addYearNoOverflow() : $start->addMonthNoOverflow();
    }

    private function lock(Factory $factory): void
    {
        DB::table('factories')->where('id', $factory->id)->lockForUpdate()->first();
    }
}
