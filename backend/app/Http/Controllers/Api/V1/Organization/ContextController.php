<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * What the Organization app loads after login: the factory the user acts for
 * and their effective permissions (UI hints only — the API enforces them).
 */
class ContextController extends Controller
{
    public function __invoke(TenantContext $context): JsonResponse
    {
        $membership = $context->membership();

        return ApiResponse::success([
            'factory_id' => $membership->factoryId,
            'is_owner' => $membership->isOwner,
            'permissions' => array_map(fn (Permission $p) => $p->value, $membership->effectivePermissions()),
        ]);
    }
}
