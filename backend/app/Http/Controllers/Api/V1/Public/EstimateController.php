<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Domain\Directory\FactoryDirectory;
use App\Domain\Pricing\QuoteCalculator;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Public\EstimateRequest;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * Public estimate at the factory's current prices. Advisory only: the final
 * amount comes from the factory's measurement. Nothing is stored.
 */
class EstimateController extends Controller
{
    public function __invoke(EstimateRequest $request, int $factory, FactoryDirectory $directory, QuoteCalculator $quotes): JsonResponse
    {
        // Same visibility as the public profile: suspended / deleted / unlocated → 404.
        $found = $directory->visible()->with('currentSubscription.plan')->findOrFail($factory);
        $estimate = $quotes->quote($found, $request->serviceItems());

        return ApiResponse::success([
            'factory' => [
                'id' => $found->id,
                'display_name' => $found->display_name,
                'accepts_orders' => $found->acceptsAppOrders(),
            ],
            'estimate' => $estimate->toArray(),
            'is_final' => false,
            'calculated_at' => now()->toIso8601String(),
        ]);
    }
}
