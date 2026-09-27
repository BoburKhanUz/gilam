<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;

/** Permission catalog (for admin tooling and, later, employee permission editors). */
class PermissionController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'permissions' => array_map(fn (Permission $permission) => [
                'key' => $permission->value,
                'group' => $permission->group(),
                'label' => $permission->label(),
                'owner_only' => $permission->isOwnerOnly(),
            ], Permission::cases()),
        ]);
    }
}
