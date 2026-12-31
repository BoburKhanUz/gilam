<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Factories\ChangeFactoryStatus;
use App\Domain\Factories\CreateFactoryWithOwner;
use App\Domain\Factories\UpdateFactory;
use App\Enums\FactoryStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ListFactoriesRequest;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Admin\StoreFactoryRequest;
use App\Http\Requests\Api\V1\Admin\UpdateFactoryRequest;
use App\Http\Resources\AdminFactoryResource;
use App\Http\Responses\ApiResponse;
use App\Models\Factory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** Super Admin: every factory on the platform. */
class FactoryController extends Controller
{
    public function index(ListFactoriesRequest $request): JsonResponse
    {
        $pattern = $request->likePattern();

        $page = Factory::query()
            ->with(['owner', 'media', 'latestSubscription.plan'])
            ->withCount('employees')
            ->withRating()
            ->when($pattern, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('display_name', 'ilike', $pattern)
                ->orWhere('legal_name', 'ilike', $pattern)
                ->orWhere('phone', 'like', $pattern)
                ->orWhere('city', 'ilike', $pattern)))
            ->when($request->validated('status'), fn (Builder $q, string $s) => $q->where('status', $s))
            ->when($request->validated('plan_id'), fn (Builder $q, int|string $plan) => $q
                ->whereHas('latestSubscription', fn (Builder $s) => $s->where('subscription_plan_id', (int) $plan)))
            ->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, AdminFactoryResource::class);
    }

    public function store(StoreFactoryRequest $request, CreateFactoryWithOwner $action): JsonResponse
    {
        $factory = $action->handle($request->user(), $request->factoryData(), $request->ownerData(), $request->plan(), $request->payment());

        return ApiResponse::success(['factory' => self::present($factory)], 'Factory created.', 201);
    }

    public function show(Factory $factory): JsonResponse
    {
        return ApiResponse::success(['factory' => self::present($factory)]);
    }

    public function update(UpdateFactoryRequest $request, Factory $factory, UpdateFactory $action): JsonResponse
    {
        DB::transaction(function () use ($request, $factory, $action) {
            $action->profile($request->user(), $factory, $request->validated());
            $action->settings($request->user(), $factory, $request->validated());
        });

        return ApiResponse::success(['factory' => self::present($factory)], 'Factory updated.');
    }

    public function suspend(ReasonRequest $request, Factory $factory, ChangeFactoryStatus $action): JsonResponse
    {
        $action->handle($request->user(), $factory, FactoryStatus::SUSPENDED, $request->reason());

        return ApiResponse::success(['factory' => self::present($factory)], 'Factory suspended.');
    }

    public function activate(ReasonRequest $request, Factory $factory, ChangeFactoryStatus $action): JsonResponse
    {
        $action->handle($request->user(), $factory, FactoryStatus::ACTIVE, $request->reason());

        return ApiResponse::success(['factory' => self::present($factory)], 'Factory activated.');
    }

    private static function present(Factory $factory): AdminFactoryResource
    {
        return new AdminFactoryResource($factory->load(['owner', 'workingHours', 'media', 'latestSubscription.plan'])
            ->loadCount(['employees', 'reviews as rating_count'])->loadAvg('reviews as rating_average', 'rating'));
    }
}
