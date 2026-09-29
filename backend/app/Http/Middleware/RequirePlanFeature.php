<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Subscriptions\SubscriptionAccessDenied;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Enums\PlanFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** `feature:<key>` — the factory's plan must include the feature (403 feature_not_in_plan). */
class RequirePlanFeature
{
    public function __construct(private readonly SubscriptionEntitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $feature = PlanFeature::from($feature);

        if (! $this->entitlements->current()->allows($feature)) {
            throw SubscriptionAccessDenied::feature($feature);
        }

        return $next($request);
    }
}
