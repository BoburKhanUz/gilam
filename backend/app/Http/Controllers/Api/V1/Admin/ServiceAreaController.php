<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\ServiceAreas\ManageServiceAreas;
use App\Domain\ServiceAreas\ServiceAreaOverview;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\UpdateDistrictRequest;
use App\Http\Requests\Api\V1\Admin\UpdateRegionRequest;
use App\Http\Resources\DistrictResource;
use App\Http\Resources\RegionResource;
use App\Http\Responses\ApiResponse;
use App\Models\District;
use App\Models\Region;
use Illuminate\Http\JsonResponse;

/** Super Admin: where the platform works (docs/architecture/SERVICE_AREAS.md §2). */
class ServiceAreaController extends Controller
{
    public function __construct(private readonly ServiceAreaOverview $overview, private readonly ManageServiceAreas $areas) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success(['regions' => RegionResource::collection($this->overview->regions())]);
    }

    public function show(Region $region): JsonResponse
    {
        return ApiResponse::success(['region' => new RegionResource($this->overview->region($region))]);
    }

    public function updateRegion(UpdateRegionRequest $request, Region $region): JsonResponse
    {
        $updated = $this->areas->setRegionOpen($request->user(), $region, $request->boolean('is_open'));

        return ApiResponse::success(['region' => new RegionResource($this->overview->region($updated))], $updated->is_open ? 'Region open.' : 'Region closed.');
    }

    public function updateDistrict(UpdateDistrictRequest $request, District $district): JsonResponse
    {
        $updated = $this->areas->updateDistrict($request->user(), $district, $request->changes());

        return ApiResponse::success(['district' => new DistrictResource($this->overview->district($updated))], 'District updated.');
    }
}
