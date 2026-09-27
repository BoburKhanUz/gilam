<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Pricing\QuoteCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\PricingPreviewRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** A quote for the caller's own factory (e.g. a customer on the phone). Nothing is stored. */
class PricingController extends Controller
{
    use CurrentFactory;

    public function preview(PricingPreviewRequest $request, QuoteCalculator $quotes): JsonResponse
    {
        $result = $quotes->quote($this->currentFactory(), $request->serviceItems(), $request->discountType(), $request->discountValue());

        return ApiResponse::success(['calculation' => $result->toArray(), 'calculated_at' => now()->toIso8601String()]);
    }
}
