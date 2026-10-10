<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Pricing\PriceResolver;
use App\Domain\Services\ManageService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\StorePriceRequest;
use App\Http\Resources\ServicePriceResource;
use App\Http\Resources\ServiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Service;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Price history of a service; a new price closes the current one (order snapshots never change). */
class ServicePriceController extends Controller
{
    /** ?at=<ISO 8601> adds the price that was in effect at that moment. */
    public function index(Request $request, Service $service, PriceResolver $resolver): JsonResponse
    {
        $validated = $request->validate(['at' => ['sometimes', 'date']]);
        $prices = $service->prices()->reorder()->orderByDesc('effective_from')->orderByDesc('id')->get();
        $data = ['prices' => ServicePriceResource::collection($prices)];

        if (isset($validated['at'])) {
            $effective = $resolver->at($service, CarbonImmutable::parse($validated['at']));
            $data['effective_price'] = $effective === null ? null : new ServicePriceResource($effective);
        }

        return ApiResponse::success($data);
    }

    public function store(StorePriceRequest $request, Service $service, ManageService $action): JsonResponse
    {
        $action->changePrice($request->user(), $service, $request->amount());

        return ApiResponse::success(['service' => new ServiceResource($service->load(['currentPrice', 'category']))], 'Price changed.', 201);
    }
}
