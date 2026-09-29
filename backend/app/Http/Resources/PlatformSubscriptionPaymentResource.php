<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A ledger row on the Super Admin payments list (Phase 12, G2). `plan` is the
 * plan in force when the payment was recorded; null with
 * `plan_recorded: false` for payments recorded before Phase 12 (D4).
 *
 * @mixin SubscriptionPayment
 */
class PlatformSubscriptionPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new SubscriptionPaymentResource($this->resource, forAdmin: true))->toArray($request),
            'factory' => ['id' => $this->factory->id, 'display_name' => $this->factory->display_name],
            'plan' => $this->plan === null ? null : ['id' => $this->plan->id, 'code' => $this->plan->code, 'name' => $this->plan->name],
            'plan_recorded' => $this->subscription_plan_id !== null,
            'recorded_by_name' => $this->recorder?->name,
        ];
    }
}
