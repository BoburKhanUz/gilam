<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Subscriptions\SubscriptionEntitlements;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Factory;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

/**
 * What the Organization app loads after login: the factory the user acts for
 * and their effective permissions (UI hints only — the API enforces them).
 * `factory` (Phase 9, G1) names the caller's own factory for every member,
 * including employees without factory.view. `subscription` (Phase 11) is
 * what the app needs to adapt — state, read-only, features, limits; no prices.
 */
class ContextController extends Controller
{
    public function __invoke(TenantContext $context, SubscriptionEntitlements $entitlements): JsonResponse
    {
        $membership = $context->membership();
        $factory = Factory::query()->findOrFail($membership->factoryId);

        return ApiResponse::success([
            'factory_id' => $membership->factoryId,
            'factory' => ['id' => $factory->id, 'display_name' => $factory->display_name, 'status' => $factory->status->value],
            'is_owner' => $membership->isOwner,
            'permissions' => array_map(fn (Permission $p) => $p->value, $membership->effectivePermissions()),
            'subscription' => $entitlements->current()->summary(),
        ]);
    }
}
