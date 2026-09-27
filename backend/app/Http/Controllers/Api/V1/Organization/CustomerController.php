<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Customers\CustomerStatistics;
use App\Domain\Customers\ManageFactoryCustomer;
use App\Enums\CustomerType;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Organization\ListCustomersRequest;
use App\Http\Requests\Api\V1\Organization\ListRequest;
use App\Http\Requests\Api\V1\Organization\StoreCustomerRequest;
use App\Http\Requests\Api\V1\Organization\UpdateCustomerRequest;
use App\Http\Resources\FactoryCustomerResource;
use App\Http\Resources\OrderSummaryResource;
use App\Http\Resources\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The factory's customers (walk-in and app customers who ordered from it).
 * Aggregates (whole UZS) — docs/api/v1/organization.md:
 *   total_billed = Σ COALESCE(final_total, estimated_total) of open/completed orders
 *   total_paid   = Σ paid_amount (net of refunds) of those orders
 *   outstanding  = Σ positive remaining_amount of those orders
 */
class CustomerController extends Controller
{
    public function index(ListCustomersRequest $request): JsonResponse
    {
        $pattern = $request->likePattern();
        $digits = preg_replace('/\D/', '', (string) $request->search());

        $page = self::withAggregates(FactoryCustomer::query())
            ->when($pattern, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'ilike', $pattern)
                ->orWhere('email', 'ilike', $pattern)
                ->when($digits !== '', fn (Builder $q) => $q->orWhere('phone', 'like', '%'.$digits.'%'))))
            ->when($request->customerType(), fn (Builder $q, string $type) => $type === CustomerType::REGISTERED->value
                ? $q->whereNotNull('user_id')
                : $q->whereNull('user_id'))
            ->when($request->customerStatus(), fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($request->outstandingOnly(), fn (Builder $q) => $q->whereHas('orders', fn (Builder $o) => self::countable($o)->where('remaining_amount', '>', 0)))
            ->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, FactoryCustomerResource::class);
    }

    public function store(StoreCustomerRequest $request, ManageFactoryCustomer $action): JsonResponse
    {
        $customer = $action->create($request->user(), $request->validated());

        return ApiResponse::success(['customer' => new FactoryCustomerResource($customer)], 'Customer created.', 201);
    }

    public function show(FactoryCustomer $customer): JsonResponse
    {
        return ApiResponse::success(['customer' => new FactoryCustomerResource(self::reload($customer))]);
    }

    public function update(UpdateCustomerRequest $request, FactoryCustomer $customer, ManageFactoryCustomer $action): JsonResponse
    {
        $action->update($request->user(), $customer, $request->validated());

        return ApiResponse::success(['customer' => new FactoryCustomerResource(self::reload($customer))], 'Customer updated.');
    }

    /** Detailed figures — definitions: docs/architecture/CUSTOMER_MANAGEMENT.md §8. */
    public function statistics(FactoryCustomer $customer, CustomerStatistics $statistics): JsonResponse
    {
        return ApiResponse::success(['statistics' => $statistics->for($customer)]);
    }

    public function block(ReasonRequest $request, FactoryCustomer $customer, ManageFactoryCustomer $action): JsonResponse
    {
        $action->block($request->user(), $customer, $request->reason());

        return ApiResponse::success(['customer' => new FactoryCustomerResource(self::reload($customer))], 'Customer blocked.');
    }

    public function unblock(Request $request, FactoryCustomer $customer, ManageFactoryCustomer $action): JsonResponse
    {
        $action->unblock($request->user(), $customer);

        return ApiResponse::success(['customer' => new FactoryCustomerResource(self::reload($customer))], 'Customer unblocked.');
    }

    public function orders(ListRequest $request, FactoryCustomer $customer): JsonResponse
    {
        $page = Order::query()
            ->where('factory_customer_id', $customer->id)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, OrderSummaryResource::class);
    }

    public function payments(ListRequest $request, FactoryCustomer $customer): JsonResponse
    {
        $page = Payment::query()
            ->with('order')
            ->whereHas('order', fn (Builder $o) => $o->where('factory_customer_id', $customer->id))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, PaymentResource::class);
    }

    /** @param Builder<FactoryCustomer> $query */
    private static function withAggregates(Builder $query): Builder
    {
        return $query
            ->withCount(['orders' => fn (Builder $o) => self::countable($o)])
            ->withSum(['orders as total_billed' => fn (Builder $o) => self::countable($o)], DB::raw('COALESCE(final_total, estimated_total)'))
            ->withSum(['orders as total_paid' => fn (Builder $o) => self::countable($o)], 'paid_amount')
            ->withSum(['orders as outstanding' => fn (Builder $o) => self::countable($o)->where('remaining_amount', '>', 0)], 'remaining_amount')
            ->withMax('orders as last_order_at', 'created_at');
    }

    private static function countable(Builder|HasMany $orders): Builder|HasMany
    {
        return $orders->whereNotIn('status', [OrderStatus::CANCELLED->value, OrderStatus::REJECTED->value]);
    }

    private static function reload(FactoryCustomer $customer): FactoryCustomer
    {
        return self::withAggregates(FactoryCustomer::query())->findOrFail($customer->id);
    }
}
