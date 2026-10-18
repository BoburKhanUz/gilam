<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use Illuminate\Database\Eloquent\Builder;

/**
 * Which audit entries the platform audit log shows in full (Phase 12, D2).
 * Platform actions — what the Super Admin manages: factories, owners,
 * subscriptions, subscription payments and plans, and the Super Admin's own
 * support and security actions (admin.*, Phase 16b) — are shown with their
 * details. Everything else happens inside a factory (orders, customers,
 * employees, services, payments, expenses, the customer app) and may carry
 * personal data: listed without metadata or the actor's name.
 */
final class PlatformAuditScope
{
    public const PLATFORM = 'platform';

    public const FACTORY = 'factory';

    /** Action prefixes of platform actions (the part before the first dot). */
    public const PLATFORM_PREFIXES = ['factory', 'owner', 'subscription', 'subscription_payment', 'subscription_plan', 'admin'];

    public static function of(string $action): string
    {
        return in_array(strstr($action, '.', true) ?: $action, self::PLATFORM_PREFIXES, true) ? self::PLATFORM : self::FACTORY;
    }

    public static function isPlatform(string $action): bool
    {
        return self::of($action) === self::PLATFORM;
    }

    /** Restricts an audit_logs query to one scope. */
    public static function apply(Builder $query, string $scope): Builder
    {
        return $query->where(function (Builder $q) use ($scope) {
            $patterns = array_map(fn (string $p) => addcslashes($p, '_%\\').'.%', self::PLATFORM_PREFIXES);
            if ($scope === self::PLATFORM) {
                foreach ($patterns as $pattern) {
                    $q->orWhere('action', 'like', $pattern);
                }
            } else {
                foreach ($patterns as $pattern) {
                    $q->where('action', 'not like', $pattern);
                }
            }
        });
    }
}
