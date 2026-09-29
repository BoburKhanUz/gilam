<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Subscriptions\ManageSubscriptionPlans;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Super Admin view of a plan. `features` is the full catalogue with this
 * plan's values (stored in subscription_plans.limits).
 *
 * @mixin SubscriptionPlan
 */
class SubscriptionPlanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'billing_interval' => $this->billing_interval->value,
            'trial_days' => $this->trial_days,
            'features' => ManageSubscriptionPlans::normalize((array) $this->limits),
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'subscriptions_count' => $this->whenCounted('subscriptions'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
