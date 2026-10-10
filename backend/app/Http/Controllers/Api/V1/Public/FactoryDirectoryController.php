<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Domain\Directory\FactoryDirectory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Public\ListFactoriesRequest;
use App\Http\Requests\Api\V1\Public\NearbyFactoriesRequest;
use App\Http\Resources\PublicFactoryResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;

/** No login needed. Only active, located factories; only public fields. */
class FactoryDirectoryController extends Controller
{
    public function __construct(private readonly FactoryDirectory $directory) {}

    public function index(ListFactoriesRequest $request): JsonResponse
    {
        $pattern = $request->likePattern();

        $page = $this->directory->visible()
            ->with(['workingHours', 'media', 'currentSubscription.plan'])
            ->when($pattern, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('display_name', 'ilike', $pattern)
                ->orWhere('city', 'ilike', $pattern)
                ->orWhere('district', 'ilike', $pattern)))
            ->when($request->city(), fn (Builder $q, string $city) => $q->where('city', 'ilike', $city))
            ->when($request->categoryId(), fn (Builder $q, int $category) => $this->directory->offering($q, $category))
            ->orderBy('display_name')->orderBy('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, PublicFactoryResource::class);
    }

    public function nearby(NearbyFactoriesRequest $request): JsonResponse
    {
        $factories = $this->directory
            ->nearby($request->latitude(), $request->longitude(), $request->radiusKm(), $request->limit(), $request->categoryId())
            ->load(['workingHours', 'media', 'currentSubscription.plan']);

        $search = [
            'latitude' => $request->latitude(),
            'longitude' => $request->longitude(),
            'radius_km' => $request->radiusKm(),
        ];

        if ($request->categoryId() !== null) {
            $search['category_id'] = $request->categoryId();
        }

        return ApiResponse::success(['factories' => PublicFactoryResource::collection($factories), 'search' => $search]);
    }

    public function show(int $factory): JsonResponse
    {
        $found = $this->directory->visible()
            ->with([
                'workingHours',
                'media',
                'currentSubscription.plan',
                'services' => fn (HasMany $q) => $q->where('is_active', true)
                    ->orderBy('sort_order')->orderBy('id')->with('currentPrice'),
            ])
            ->findOrFail($factory);

        return ApiResponse::success(['factory' => new PublicFactoryResource($found)]);
    }
}
