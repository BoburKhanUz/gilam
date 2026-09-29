<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Reports\FactoryDashboard;
use App\Domain\Subscriptions\AdvancedReports;
use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\DashboardRequest;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** Metric definitions: docs/architecture/FACTORY_MANAGEMENT.md §6, FINANCE_ANALYTICS.md §9. */
class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, FactoryDashboard $dashboard, TenantContext $context, SubscriptionEntitlements $entitlements): JsonResponse
    {
        $period = $request->reportPeriod();
        AdvancedReports::authorize($period, $entitlements->current());

        return ApiResponse::success(['dashboard' => $dashboard->build($context->factoryId(), $period)]);
    }
}
