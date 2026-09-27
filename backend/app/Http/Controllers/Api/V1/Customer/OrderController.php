<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Pricing\OrderCalculation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\ListRequest;
use App\Http\Resources\CustomerOrderResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Read-only order history of the signed-in customer, across factories
 * (orders placed through any record linked to their account). Order
 * creation and workflow belong to the order-management phase.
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

    /** Estimate vs final of one of the customer's own orders; anyone else's → 404. */
    public function calculation(Request $request, string $order, OrderCalculation $calculations): JsonResponse
    {
        $found = Order::query()->forCustomer($request->user())->whereKey(ctype_digit($order) ? (int) $order : 0)->firstOrFail();
        Gate::authorize('view', $found);

        return ApiResponse::success(['calculation' => $calculations->describe($found)]);
    }
}
