<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\CustomerAccount\CustomerProfiles;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Customer\UpdateProfileRequest;
use App\Http\Requests\Api\V1\Customer\UploadAvatarRequest;
use App\Http\Resources\CustomerProfileResource;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in customer's own profile — there is no {id}: nobody else's is reachable. */
class ProfileController extends Controller
{
    public function __construct(private readonly CustomerProfiles $profiles) {}

    public function show(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $this->profiles->update($request->user(), $request->safe()->except('current_password'));

        return $this->respond($request, 'Profile updated.');
    }

    public function uploadAvatar(UploadAvatarRequest $request): JsonResponse
    {
        $this->profiles->setAvatar($request->user(), $request->file('avatar'));

        return $this->respond($request, 'Avatar updated.');
    }

    public function removeAvatar(Request $request): JsonResponse
    {
        $removed = $this->profiles->removeAvatar($request->user());

        return $this->respond($request, $removed ? 'Avatar removed.' : 'There was no avatar.');
    }

    private function respond(Request $request, string $message = 'OK'): JsonResponse
    {
        $profile = $this->profiles->profileOf($request->user())->load(['user', 'media']);

        return ApiResponse::success(['profile' => new CustomerProfileResource($profile)], $message);
    }
}
