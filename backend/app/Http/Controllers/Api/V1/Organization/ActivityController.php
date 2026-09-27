<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListActivityRequest;
use App\Http\Resources\ActivityResource;
use App\Http\Responses\ApiResponse;
use App\Models\OrderStatusHistory;
use Illuminate\Http\JsonResponse;

/**
 * The factory's activity feed (Phase 9, G5): events of its own orders,
 * newest first, derived from the append-only status history. `actor=customer`
 * keeps what customers did (new app orders, confirmations, cancellations).
 * In-app only; push is Phase 13.
 */
class ActivityController extends Controller
{
    public function __invoke(ListActivityRequest $request): JsonResponse
    {
        $page = OrderStatusHistory::query()
            ->when($request->validated('actor'), fn ($q, string $actor) => $actor === 'customer'
                ? $q->where('metadata->actor_role', 'customer')
                : $q->where(fn ($q) => $q->whereNull('metadata->actor_role')->orWhere('metadata->actor_role', '!=', 'customer')))
            ->with(['order.factoryCustomer', 'changedBy'])
            ->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, ActivityResource::class);
    }
}
