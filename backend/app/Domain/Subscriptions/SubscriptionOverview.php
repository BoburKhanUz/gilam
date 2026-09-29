<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\PlanFeature;
use App\Http\Resources\SubscriptionPaymentResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\Employee;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;

/**
 * One factory's subscription as shown to its owner (organization/subscription,
 * `subscription.view`) or to the Super Admin (who also sees every term and
 * the internal payment fields). Scoped by the factory id passed in — never
 * by client input.
 */
final class SubscriptionOverview
{
    /** @return array<string, mixed> */
    public static function build(int $factoryId, Entitlements $entitlements, bool $forAdmin): array
    {
        $s = $entitlements->subscription;

        $payments = SubscriptionPayment::withoutGlobalScopes()
            ->where('factory_id', $factoryId)
            ->orderByDesc('paid_at')->orderByDesc('id')
            ->get();

        return [
            'subscription' => [
                ...$entitlements->summary(),
                'price' => $s?->price,
                'billing_interval' => $s?->billing_interval->value,
                'current_period_starts_at' => $s?->current_period_starts_at?->toIso8601String(),
            ],
            'usage' => [
                PlanFeature::MAX_EMPLOYEES->value => [
                    'used' => Employee::withoutGlobalScopes()->where('factory_id', $factoryId)->whereNull('deleted_at')->count(),
                    'allowed' => $entitlements->limit(PlanFeature::MAX_EMPLOYEES),
                ],
            ],
            'payments' => $payments->map(fn (SubscriptionPayment $p) => (new SubscriptionPaymentResource($p, $forAdmin))->resolve())->all(),
            ...($forAdmin ? ['history' => SubscriptionResource::collection(
                Subscription::withoutGlobalScopes()->with('plan')->where('factory_id', $factoryId)->orderByDesc('id')->get()
            )->resolve()] : []),
        ];
    }
}
