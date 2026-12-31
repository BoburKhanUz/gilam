<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Factories\ReplaceWorkingHours;
use App\Domain\Factories\UpdateFactory;
use App\Domain\ServiceAreas\SetFactoryDistricts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ReplaceDistrictsRequest;
use App\Http\Requests\Api\V1\Organization\ReplaceWorkingHoursRequest;
use App\Http\Requests\Api\V1\Organization\UpdateSettingsRequest;
use App\Http\Resources\FactoryResource;
use App\Http\Resources\WorkingHourResource;
use App\Http\Responses\ApiResponse;
use App\Models\Factory;
use Illuminate\Http\JsonResponse;

class SettingsController extends Controller
{
    use CurrentFactory;

    public function show(): JsonResponse
    {
        return ApiResponse::success(['settings' => FactoryResource::settings($this->currentFactory())]);
    }

    public function update(UpdateSettingsRequest $request, UpdateFactory $action): JsonResponse
    {
        $factory = $action->settings($request->user(), $this->currentFactory(), $request->validated());

        return ApiResponse::success(['settings' => FactoryResource::settings($factory)], 'Settings updated.');
    }

    public function workingHours(): JsonResponse
    {
        return ApiResponse::success(['working_hours' => WorkingHourResource::collection($this->currentFactory()->workingHours)]);
    }

    public function replaceWorkingHours(ReplaceWorkingHoursRequest $request, ReplaceWorkingHours $action): JsonResponse
    {
        $factory = $this->currentFactory();
        $action->handle($request->user(), $factory, $request->days());

        return ApiResponse::success(['working_hours' => WorkingHourResource::collection($factory->workingHours()->get())], 'Working hours updated.');
    }

    public function districts(): JsonResponse
    {
        return ApiResponse::success(['district_ids' => $this->districtIds($this->currentFactory())]);
    }

    public function replaceDistricts(ReplaceDistrictsRequest $request, SetFactoryDistricts $action): JsonResponse
    {
        $factory = $this->currentFactory();
        $action->handle($request->user(), $factory, $request->districtIds());

        return ApiResponse::success(['district_ids' => $this->districtIds($factory)], 'Districts updated.');
    }

    /** @return list<int> */
    private function districtIds(Factory $factory): array
    {
        return $factory->districts()->orderBy('districts.id')->pluck('districts.id')->all();
    }
}
