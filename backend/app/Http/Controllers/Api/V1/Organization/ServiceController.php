<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Services\ManageService;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListServicesRequest;
use App\Http\Requests\Api\V1\Organization\ReorderServicesRequest;
use App\Http\Requests\Api\V1\Organization\StoreServiceRequest;
use App\Http\Requests\Api\V1\Organization\UpdateServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Http\Responses\ApiResponse;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ServiceController extends Controller
{
    public function __construct(private readonly ManageService $services) {}

    public function index(ListServicesRequest $request): JsonResponse
    {
        $page = Service::query()
            ->with('currentPrice')
            // Without services.view (orders.update only): what can be added to an order.
            ->unless($request->user()->can(Permission::SERVICES_VIEW->value), fn (Builder $q) => $q->where('is_active', true))
            ->when($request->likePattern(), fn (Builder $q, string $p) => $q->where('name', 'ilike', $p))
            ->when($request->validated('status'), fn (Builder $q, string $s) => $q->where('is_active', $s === 'active'))
            ->orderBy('sort_order')->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, ServiceResource::class);
    }

    public function store(StoreServiceRequest $request): JsonResponse
    {
        $price = $request->initialPrice();

        if ($price !== null) {
            Gate::authorize(Permission::PRICING_MANAGE->value);
        }

        $service = $this->services->create($request->user(), $request->safe()->except('price'), $price);

        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))], 'Service created.', 201);
    }

    public function show(Service $service): JsonResponse
    {
        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))]);
    }

    public function update(UpdateServiceRequest $request, Service $service): JsonResponse
    {
        $service = $this->services->update($request->user(), $service, $request->validated());

        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))], 'Service updated.');
    }

    public function activate(Request $request, Service $service): JsonResponse
    {
        $service = $this->services->setActive($request->user(), $service, true);

        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))], 'Service activated.');
    }

    public function deactivate(Request $request, Service $service): JsonResponse
    {
        $service = $this->services->setActive($request->user(), $service, false);

        return ApiResponse::success(['service' => new ServiceResource($service->load('currentPrice'))], 'Service deactivated.');
    }

    public function reorder(ReorderServicesRequest $request): JsonResponse
    {
        $this->services->reorder($request->user(), $request->serviceIds());

        $services = Service::query()->with('currentPrice')->orderBy('sort_order')->orderBy('id')->get();

        return ApiResponse::success(['services' => ServiceResource::collection($services)], 'Services reordered.');
    }
}
