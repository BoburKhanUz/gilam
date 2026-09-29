<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Enums\PlanFeature;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin: the plan catalogue (spec §42). Plans are never deleted —
 * subscriptions reference them — only deactivated, which stops new
 * assignments; existing subscriptions keep their price snapshot.
 */
final class ManageSubscriptionPlans
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param  array<string, mixed>  $data  validated; `features` in API form */
    public function create(User $admin, array $data): SubscriptionPlan
    {
        return DB::transaction(function () use ($admin, $data) {
            $plan = new SubscriptionPlan;
            $plan->forceFill([
                ...array_intersect_key($data, array_flip(['code', 'name', 'description', 'price', 'billing_interval', 'trial_days', 'sort_order'])),
                'limits' => self::normalize($data['features'] ?? []),
                'is_active' => true,
            ])->save();

            $this->audit->record($admin, AuditAction::SUBSCRIPTION_PLAN_CREATED, $plan,
                ['code' => $plan->code, 'price' => $plan->price, 'features' => $plan->limits]);

            return $plan->refresh();
        });
    }

    /** @param  array<string, mixed>  $data  validated; features merge into the current ones */
    public function update(User $admin, SubscriptionPlan $plan, array $data): SubscriptionPlan
    {
        return DB::transaction(function () use ($admin, $plan, $data) {
            $plan->fill(array_intersect_key($data, array_flip(['name', 'description', 'price', 'billing_interval', 'trial_days', 'sort_order'])));

            if (array_key_exists('features', $data)) {
                $plan->limits = self::normalize([...self::normalize((array) $plan->limits), ...$data['features']]);
            }

            if (! $plan->isDirty()) {
                return $plan;
            }

            $changes = AuditLogger::changes($plan);
            $plan->save();
            $this->audit->record($admin, AuditAction::SUBSCRIPTION_PLAN_UPDATED, $plan, ['code' => $plan->code, 'changes' => $changes]);

            return $plan->refresh();
        });
    }

    public function setActive(User $admin, SubscriptionPlan $plan, bool $active): SubscriptionPlan
    {
        if ($plan->is_active === $active) {
            return $plan;
        }

        return DB::transaction(function () use ($admin, $plan, $active) {
            $plan->forceFill(['is_active' => $active])->save();
            $this->audit->record($admin, $active ? AuditAction::SUBSCRIPTION_PLAN_ACTIVATED : AuditAction::SUBSCRIPTION_PLAN_DEACTIVATED,
                $plan, ['code' => $plan->code]);

            return $plan;
        });
    }

    /**
     * The stored form: every catalogue key present — flags as booleans
     * (absent = false), limits as integers or null (= unlimited).
     *
     * @param  array<string, mixed>  $features
     * @return array<string, bool|int|null>
     */
    public static function normalize(array $features): array
    {
        $out = [];
        foreach (PlanFeature::cases() as $feature) {
            $value = $features[$feature->value] ?? null;
            $out[$feature->value] = $feature->isLimit()
                ? ($value === null ? null : (int) $value)
                : $value === true;
        }

        return $out;
    }
}
