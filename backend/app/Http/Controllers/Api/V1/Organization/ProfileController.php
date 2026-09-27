<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Factories\SetFactoryLogo;
use App\Domain\Factories\UpdateFactory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\UpdateProfileRequest;
use App\Http\Requests\Api\V1\Organization\UploadLogoRequest;
use App\Http\Resources\FactoryResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    use CurrentFactory;

    public function show(): JsonResponse
    {
        return ApiResponse::success(['factory' => new FactoryResource($this->currentFactory()->load(['workingHours', 'media']))]);
    }

    public function update(UpdateProfileRequest $request, UpdateFactory $action): JsonResponse
    {
        $factory = $action->profile($request->user(), $this->currentFactory(), $request->validated());

        return ApiResponse::success(['factory' => new FactoryResource($factory->load(['workingHours', 'media']))], 'Profile updated.');
    }

    public function logo(UploadLogoRequest $request, SetFactoryLogo $action): JsonResponse
    {
        $factory = $this->currentFactory();
        $action->handle($request->user(), $factory, $request->file('logo'));

        return ApiResponse::success(['logo_url' => SetFactoryLogo::url($factory)], 'Logo updated.');
    }
}
