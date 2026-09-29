<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\SubscriptionPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A manual subscription payment. `forAdmin` adds the internal fields
 * (who recorded it, notes) that organization responses never include
 * (SUBSCRIPTION_SAAS.md §11).
 *
 * @mixin SubscriptionPayment
 */
class SubscriptionPaymentResource extends JsonResource
{
    public function __construct($resource, private readonly bool $forAdmin = false)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subscription_id' => $this->subscription_id,
            'amount' => $this->amount,
            'method' => $this->method->value,
            'reference' => $this->reference,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'period_starts_at' => $this->period_starts_at?->toIso8601String(),
            'period_ends_at' => $this->period_ends_at?->toIso8601String(),
            ...($this->forAdmin ? [
                'recorded_by' => $this->recorded_by,
                'notes' => $this->notes,
                'created_at' => $this->created_at?->toIso8601String(),
            ] : []),
        ];
    }
}
