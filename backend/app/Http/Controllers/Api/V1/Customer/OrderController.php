<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\ManageFactoryCustomer;
use App\Domain\Directory\FactoryDirectory;
use App\Domain\DomainRuleViolation;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\ReviewOrder;
use App\Domain\Pricing\OrderCalculation;
use App\Enums\OrderSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Customer\ListOwnOrdersRequest;
use App\Http\Requests\Api\V1\Customer\PlaceOrderRequest;
use App\Http\Requests\Api\V1\Customer\ReviewOrderRequest;
use App\Http\Resources\CustomerOrderResource;
use App\Http\Resources\OrderDetailResource;
use App\Http\Responses\ApiResponse;
use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The signed-in customer's orders, across factories. {order} is always
 * looked up among the customer's own orders (anyone else's → 404); there is
 * never a customer id in the path. ORDER_MANAGEMENT.md §4, §7.
 */
class OrderController extends Controller
{
    public function index(ListOwnOrdersRequest $request): JsonResponse
    {
        $page = Order::query()
            ->forCustomer($request->user())
            ->when($request->validated('state'), fn ($q, string $state) => $state === 'closed'
                ? $q->whereIn('status', ListOwnOrdersRequest::closedStatuses())
                : $q->whereNotIn('status', ListOwnOrdersRequest::closedStatuses()))
            ->with(['factory' => fn ($q) => $q->withTrashed()])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, CustomerOrderResource::class);
    }

    public function store(PlaceOrderRequest $request, int $factory, FactoryDirectory $directory, ManageFactoryCustomer $customers, PlaceOrder $place): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $found = $directory->visible()->findOrFail($factory); // suspended / unknown → 404

        $details = [
            'pickup_required' => $request->boolean('pickup_required'),
            'delivery_required' => $request->boolean('delivery_required'),
            'customer_note' => $request->validated('customer_note'),
        ];

        foreach (['pickup', 'delivery'] as $leg) {
            $id = $details["{$leg}_required"] ? $request->validated("{$leg}_address_id") : null;
            $address = $id === null ? null : $this->ownAddress($user, (int) $id);
            $details["{$leg}_address"] = $address?->toSnapshot($user->phone);
            $details["{$leg}_address_id"] = $address?->id;
            $details["{$leg}_district_id"] = $address?->district_id;
        }

        // One transaction (Phase 15, QF5): a failed placement leaves no new
        // customer record at the factory behind.
        $order = DB::transaction(fn () => $place->handle($customers->forPlatformCustomer($found->id, $user), OrderSource::APP, $user, $request->serviceItems(), $details));

        return ApiResponse::success(['order' => $this->present($order)], 'Order placed.', 201);
    }

    public function show(Request $request, string $order): JsonResponse
    {
        return ApiResponse::success(['order' => $this->present($this->own($request, $order))]);
    }

    public function cancel(ReasonRequest $request, string $order, OrderWorkflow $workflow): JsonResponse
    {
        $cancelled = $workflow->cancelByCustomer($this->own($request, $order), $request->user(), $request->reason());

        return ApiResponse::success(['order' => $this->present($cancelled)], 'Order cancelled.');
    }

    public function confirmFinal(Request $request, string $order, OrderWorkflow $workflow): JsonResponse
    {
        $confirmed = $workflow->confirmFinalPrice($this->own($request, $order), $request->user());

        return ApiResponse::success(['order' => $this->present($confirmed)], 'Final price confirmed.');
    }

    public function review(ReviewOrderRequest $request, string $order, ReviewOrder $reviews): JsonResponse
    {
        $reviewed = $reviews->handle($this->own($request, $order), $request->user(), $request->rating());

        return ApiResponse::success(['order' => $this->present($reviewed)], 'Thank you for your review.', 201);
    }

    /** Estimate vs final of one of the customer's own orders; anyone else's → 404. */
    public function calculation(Request $request, string $order, OrderCalculation $calculations): JsonResponse
    {
        return ApiResponse::success(['calculation' => $calculations->describe($this->own($request, $order))]);
    }

    private function own(Request $request, string $id): Order
    {
        $order = Order::query()->forCustomer($request->user())->whereKey(ctype_digit($id) ? (int) $id : 0)->firstOrFail();
        Gate::authorize('view', $order);

        return $order;
    }

    private function ownAddress(User $user, int $id): CustomerAddress
    {
        return $user->customerProfile?->addresses()->find($id)
            ?? throw new DomainRuleViolation('Unknown address: use one of your own saved addresses.');
    }

    private function present(Order $order): OrderDetailResource
    {
        return new OrderDetailResource($order->load(['factory' => fn ($q) => $q->withTrashed(), 'items', 'statusHistory', 'review']), forStaff: false);
    }
}
