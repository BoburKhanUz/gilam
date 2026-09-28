<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Reports\FactoryAnalytics;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\AnalyticsRequest;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * Analytics (`analytics.view`) — definitions: docs/architecture/FINANCE_ANALYTICS.md §9.
 * The tenant context is request state: always method-injected (routes cache controller instances).
 */
class AnalyticsController extends Controller
{
    public function trend(AnalyticsRequest $request, FactoryAnalytics $analytics, TenantContext $context): JsonResponse
    {
        return ApiResponse::success(['trend' => $analytics->trend($context->factoryId(), $request->reportPeriod(), $request->bucket())]);
    }

    public function services(AnalyticsRequest $request, FactoryAnalytics $analytics, TenantContext $context): JsonResponse
    {
        return ApiResponse::success(['services' => $analytics->services($context->factoryId(), $request->reportPeriod())]);
    }

    /** Top customers carry names and phones: they need customers.view as well. */
    public function customers(AnalyticsRequest $request, FactoryAnalytics $analytics, TenantContext $context): JsonResponse
    {
        return ApiResponse::success(['customers' => $analytics->customers($context->factoryId(), $request->reportPeriod(),
            withTopCustomers: $context->membership()->allows(Permission::CUSTOMERS_VIEW))]);
    }
}
