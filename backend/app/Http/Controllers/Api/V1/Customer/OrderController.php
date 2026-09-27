<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListRequest;
use App\Http\Resources\CustomerOrderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

/**
 * Read-only order history of the signed-in customer, across factories
 * (orders placed through any record linked to their account). Order
 * creation and workflow belong to Phase 8.
 */
class OrderController extends Controller
{
    public function index(ListRequest $request): JsonResponse
    {
        $page = Order::query()
            ->forCustomer($request->user())
            ->with(['factory' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, CustomerOrderResource::class);
    }
}
