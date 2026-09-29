<?php

declare(strict_types=1);

namespace App\Domain\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Loads a factory's latest subscription (the live one first) and resolves
 * its entitlements. The tenant's own result is memoised on the request's
 * tenant context (reset whenever the context is set), so a change applies
 * on the next request and needs no cache invalidation.
 */
final class SubscriptionEntitlements
{
    public function __construct(private readonly TenantContext $context) {}

    public function forFactory(int $factoryId): Entitlements
    {
        if ($this->context->hasFactory() && $this->context->factoryId() === $factoryId && $this->context->entitlements() !== null) {
            return $this->context->entitlements();
        }

        $entitlements = Entitlements::resolve(self::latest($factoryId), CarbonImmutable::now(), self::graceDays());

        if ($this->context->hasFactory() && $this->context->factoryId() === $factoryId) {
            $this->context->rememberEntitlements($entitlements);
        }

        return $entitlements;
    }

    /** The current tenant's entitlements. */
    public function current(): Entitlements
    {
        return $this->forFactory($this->context->factoryId());
    }

    /** Live row if any, otherwise the most recent ended one. */
    public static function latest(int $factoryId): ?Subscription
    {
        return Subscription::withoutGlobalScopes()->with('plan')
            ->where('factory_id', $factoryId)
            ->orderByRaw('CASE WHEN status IN ('.implode(',', array_fill(0, count(SubscriptionStatus::live()), '?')).') THEN 0 ELSE 1 END', SubscriptionStatus::live())
            ->orderByDesc('id')
            ->first();
    }

    public static function graceDays(): int
    {
        return max(0, (int) config('platform.subscriptions.grace_days', 7));
    }
}
