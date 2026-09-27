<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Staff\UpdateFactoryOwner;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Admin\UpdateOwnerRequest;
use App\Http\Requests\Api\V1\Organization\ResetPasswordRequest;
use App\Http\Resources\StaffResource;
use App\Http\Responses\ApiResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super Admin: factory owner accounts ({owner} only binds users with the factory_owner role). */
class FactoryOwnerController extends Controller
{
    public function __construct(private readonly UpdateFactoryOwner $owners) {}

    public function show(User $owner): JsonResponse
    {
        return ApiResponse::success(self::present($owner));
    }

    public function update(UpdateOwnerRequest $request, User $owner): JsonResponse
    {
        $this->owners->identity($request->user(), $owner, $request->validated());

        return ApiResponse::success(self::present($owner), 'Owner updated.');
    }

    public function suspend(ReasonRequest $request, User $owner): JsonResponse
    {
        $this->owners->suspend($request->user(), $owner, $request->reason());

        return ApiResponse::success(self::present($owner), 'Owner suspended. All sessions were ended.');
    }

    public function activate(Request $request, User $owner): JsonResponse
    {
        $this->owners->activate($request->user(), $owner);

        return ApiResponse::success(self::present($owner), 'Owner activated.');
    }

    public function resetPassword(ResetPasswordRequest $request, User $owner): JsonResponse
    {
        $this->owners->resetPassword($request->user(), $owner, (string) $request->validated('password'));

        return ApiResponse::success(message: 'Password reset. All sessions of the owner were ended.');
    }

    /** @return array<string, mixed> */
    private static function present(User $owner): array
    {
        $factory = $owner->ownedFactory;

        return [
            'owner' => new StaffResource($owner->refresh()),
            'factory' => $factory === null ? null : ['id' => $factory->id, 'display_name' => $factory->display_name, 'status' => $factory->status->value],
        ];
    }
}
