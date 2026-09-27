<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Factories\ReplaceWorkingHours;
use App\Domain\Factories\UpdateFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ReplaceWorkingHoursRequest;
use App\Http\Requests\Api\V1\Organization\UpdateSettingsRequest;
use App\Http\Resources\FactoryResource;
use App\Http\Resources\WorkingHourResource;
use App\Http\Responses\ApiResponse;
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
}
