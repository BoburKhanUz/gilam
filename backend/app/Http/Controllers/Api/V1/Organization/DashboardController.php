<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Reports\FactoryDashboard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\DashboardRequest;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/** Metric definitions: docs/architecture/FACTORY_MANAGEMENT.md §6, FINANCE_ANALYTICS.md §9. */
class DashboardController extends Controller
{
    public function __invoke(DashboardRequest $request, FactoryDashboard $dashboard, TenantContext $context): JsonResponse
    {
        return ApiResponse::success(['dashboard' => $dashboard->build($context->factoryId(), $request->reportPeriod())]);
    }
}
