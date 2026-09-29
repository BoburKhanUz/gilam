<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Domain\Subscriptions\SubscriptionOverview;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * The factory's own subscription (`subscription.view`): plan, state, dates,
 * features, limits with usage and its payment history. Renewal is arranged
 * with the platform (no in-app payment; decision D3).
 */
class SubscriptionController extends Controller
{
    public function __invoke(TenantContext $context, SubscriptionEntitlements $entitlements): JsonResponse
    {
        return ApiResponse::success(SubscriptionOverview::build($context->factoryId(), $entitlements->current(), forAdmin: false));
    }
}
