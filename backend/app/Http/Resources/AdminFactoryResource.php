<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Subscriptions\Entitlements;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Models\Factory;
use Illuminate\Http\Request;

/**
 * Super Admin view: the factory plus its owner account, headcount and
 * subscription summary (SUBSCRIPTION_SAAS.md §10).
 *
 * @mixin Factory
 */
class AdminFactoryResource extends FactoryResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'owner' => new StaffResource($this->whenLoaded('owner')),
            'employees_count' => $this->whenCounted('employees'),
            'rating' => $this->rating(),
            'subscription' => $this->when($this->resource->relationLoaded('latestSubscription'), fn () => Entitlements::resolve(
                $this->latestSubscription, now(), SubscriptionEntitlements::graceDays())->summary()),
        ];
    }
}
