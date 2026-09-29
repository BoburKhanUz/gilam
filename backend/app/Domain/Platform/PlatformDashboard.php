<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Audit\AuditAction;
use App\Domain\Reports\ReportPeriod;
use App\Domain\Subscriptions\Entitlements;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Enums\FactoryStatus;
use App\Enums\PlanFeature;
use App\Enums\SubscriptionState;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin platform figures (docs/architecture/SUPER_ADMIN_WEB.md §7 G1,
 * §9 definitions, decision D6). Subscription states are each factory's
 * latest term resolved by the same Entitlements rules the API enforces —
 * never recomputed here. Money is "subscription payments received": cash
 * recorded in the ledger by paid_at; no revenue, profit or MRR.
 */
final class PlatformDashboard
{
    /** @return array<string, mixed> */
    public function build(ReportPeriod $period): array
    {
        $now = CarbonImmutable::now();
        $start = $period->startUtc();
        $end = $period->endUtcExclusive();

        $factories = DB::table('factories')->whereNull('deleted_at')
            ->selectRaw('status, count(*) AS n')->groupBy('status')->pluck('n', 'status');
        $factoryIds = DB::table('factories')->whereNull('deleted_at')->pluck('id');

        // Each factory's latest term (the live one when there is one), with its plan.
        $latest = Subscription::withoutGlobalScopes()->with('plan')
            ->whereIn('id', DB::table('subscriptions')->whereIn('factory_id', $factoryIds)
                ->selectRaw('max(id)')->groupBy('factory_id'))
            ->get();
        $resolved = $latest->map(fn (Subscription $s) => Entitlements::resolve($s, $now, SubscriptionEntitlements::graceDays()));

        $states = array_fill_keys(array_map(fn (SubscriptionState $s) => $s->value, SubscriptionState::cases()), 0);
        foreach ($resolved as $e) {
            $states[$e->state->value]++;
        }
        $states[SubscriptionState::NONE->value] = $factoryIds->count() - $resolved->count();

        $employees = DB::table('employees')->whereNull('deleted_at')->whereIn('factory_id', $factoryIds)
            ->selectRaw('factory_id, count(*) AS n')->groupBy('factory_id')->pluck('n', 'factory_id');

        $money = DB::table('subscription_payments')->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
            ->selectRaw('COALESCE(SUM(amount), 0) AS amount, count(*) AS n')->first();

        return [
            'period' => $period->toArray(),
            'factories' => [
                'total' => $factoryIds->count(),
                'active' => (int) ($factories[FactoryStatus::ACTIVE->value] ?? 0),
                'suspended' => (int) ($factories[FactoryStatus::SUSPENDED->value] ?? 0),
            ],
            'subscriptions' => $states,
            'plans' => $this->planDistribution($resolved),
            'employees' => [
                'total' => (int) $employees->sum(),
                'factories_at_limit' => $resolved->filter(fn (Entitlements $e) => ! $e->readOnly()
                    && $e->limit(PlanFeature::MAX_EMPLOYEES) !== null
                    && (int) ($employees[$e->subscription->factory_id] ?? 0) >= $e->limit(PlanFeature::MAX_EMPLOYEES))->count(),
            ],
            'payments_received' => ['amount' => (int) $money->amount, 'count' => (int) $money->n],
            'new_subscriptions' => DB::table('subscriptions')->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'cancellations' => DB::table('subscriptions')->where('cancelled_at', '>=', $start)->where('cancelled_at', '<', $end)->count(),
            'expirations' => DB::table('audit_logs')->where('action', AuditAction::SUBSCRIPTION_STATUS_CHANGED->value)
                ->whereRaw("metadata->>'to' = ?", [SubscriptionState::EXPIRED->value])
                ->where('created_at', '>=', $start)->where('created_at', '<', $end)->count(),
            'payments_by_month' => $this->byMonth($period),
        ];
    }

    /**
     * Factories on each plan among running terms (trialing, active, past due).
     *
     * @param  Collection<int, Entitlements>  $resolved
     * @return list<array{plan: array{id: int, code: string, name: string, is_active: bool}, factories: int}>
     */
    private function planDistribution(Collection $resolved): array
    {
        return $resolved->reject(fn (Entitlements $e) => $e->readOnly() || $e->plan === null)
            ->groupBy(fn (Entitlements $e) => $e->plan->id)
            ->map(fn (Collection $group) => [
                'plan' => [
                    'id' => $group->first()->plan->id,
                    'code' => $group->first()->plan->code,
                    'name' => $group->first()->plan->name,
                    'is_active' => $group->first()->plan->is_active,
                ],
                'factories' => $group->count(),
                'sort' => [$group->first()->plan->sort_order, $group->first()->plan->id],
            ])
            ->sortBy('sort')->values()
            ->map(fn (array $row) => ['plan' => $row['plan'], 'factories' => $row['factories']])
            ->all();
    }

    /**
     * Payments received per calendar month (Asia/Tashkent) of the period,
     * zero-filled, oldest first.
     *
     * @return list<array{month: string, amount: int, count: int}>
     */
    private function byMonth(ReportPeriod $period): array
    {
        $rows = DB::table('subscription_payments')
            ->where('paid_at', '>=', $period->startUtc())->where('paid_at', '<', $period->endUtcExclusive())
            ->selectRaw("to_char((paid_at AT TIME ZONE 'UTC') AT TIME ZONE ?, 'YYYY-MM') AS month, SUM(amount) AS amount, count(*) AS n", [ReportPeriod::timezone()])
            ->groupBy('month')->get()->keyBy('month');

        $months = [];
        for ($m = $period->from->startOfMonth(); $m->lessThanOrEqualTo($period->to); $m = $m->addMonthNoOverflow()) {
            $key = $m->format('Y-m');
            $months[] = ['month' => $key, 'amount' => (int) ($rows[$key]->amount ?? 0), 'count' => (int) ($rows[$key]->n ?? 0)];
        }

        return $months;
    }
}
