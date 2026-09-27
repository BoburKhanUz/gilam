<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Services\ManageService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\StorePriceRequest;
use App\Http\Resources\ServicePriceResource;
use App\Http\Resources\ServiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Service;
use Illuminate\Http\JsonResponse;

/** Price history of a service; a new price closes the current one (order snapshots never change). */
class ServicePriceController extends Controller
{
    public function index(Service $service): JsonResponse
    {
        $prices = $service->prices()->reorder()->orderByDesc('effective_from')->orderByDesc('id')->get();

        return ApiResponse::success(['prices' => ServicePriceResource::collection($prices)]);
    }

    public function store(StorePriceRequest $request, Service $service, ManageService $action): JsonResponse
    {
        $action->changePrice($request->user(), $service, $request->amount());

        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))], 'Price changed.', 201);
    }
}
