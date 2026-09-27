<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListRequest;
use App\Http\Resources\CustomerNotificationResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use Illuminate\Http\JsonResponse;

/**
 * The customer's activity feed: events of their own orders, newest first
 * (Phase 8, CUSTOMER_MOBILE_APP.md §15). Read-only and derived from the
 * append-only status history; push delivery and stored read state are
 * Phase 13.
 */
class NotificationController extends Controller
{
    public function index(ListRequest $request): JsonResponse
    {
        $page = OrderStatusHistory::query()
            ->whereIn('order_id', Order::query()->forCustomer($request->user())->select('id'))
            ->with(['order.factory' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, CustomerNotificationResource::class);
    }
}
