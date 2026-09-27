<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Pricing\OrderCalculation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\OrderCalculationPreviewRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

/**
 * An order's estimate vs final calculation from its own price snapshots
 * ({order} binds inside the tenant: other factories' orders are 404).
 */
class OrderCalculationController extends Controller
{
    public function __construct(private readonly OrderCalculation $calculations) {}

    public function show(Order $order): JsonResponse
    {
        return ApiResponse::success(['calculation' => $this->calculations->describe($order)]);
    }

    /** The final calculation with measurements about to be recorded. Nothing is stored. */
    public function preview(OrderCalculationPreviewRequest $request, Order $order): JsonResponse
    {
        $preview = $this->calculations->preview($order, $request->measurements());

        return ApiResponse::success(['calculation' => $this->calculations->describe($order, $preview, isPreview: true)]);
    }
}
