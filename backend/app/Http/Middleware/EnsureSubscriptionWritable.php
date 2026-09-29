<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Subscriptions\SubscriptionAccessDenied;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Read-only gate for organization routes (decision D3): when the factory's
 * subscription is expired, cancelled or absent, every state-changing request
 * is refused (403 subscription_read_only); reading keeps working. Runs after
 * route binding and the permission check (middleware priority), so a foreign
 * record is still 404 and a missing permission still reads as such.
 */
class EnsureSubscriptionWritable
{
    /** POST routes that compute and store nothing. */
    private const NON_MUTATING = [
        'v1.organization.pricing.preview',
        'v1.organization.orders.calculation.preview',
    ];

    public function __construct(private readonly SubscriptionEntitlements $entitlements) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! in_array($request->route()?->getName(), self::NON_MUTATING, true)
            && $this->entitlements->current()->readOnly()) {
            throw SubscriptionAccessDenied::readOnly();
        }

        return $next($request);
    }
}
