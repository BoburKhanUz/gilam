<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Orders\OrderAttention;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\SetOrderDiscount;
use App\Domain\Orders\UpdateOrderDetails;
use App\Enums\OrderPaymentState;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Concerns\OrderInput;
use App\Http\Requests\Api\V1\Organization\ListOrdersRequest;
use App\Http\Requests\Api\V1\Organization\PlaceOrderRequest;
use App\Http\Requests\Api\V1\Organization\SetDiscountRequest;
use App\Http\Requests\Api\V1\Organization\UpdateOrderRequest;
use App\Http\Resources\OrderDetailResource;
use App\Http\Resources\OrderListResource;
use App\Http\Responses\ApiResponse;
use App\Models\FactoryCustomer;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/** The factory's orders ({order} binds inside the tenant: other factories' → 404). */
class OrderController extends Controller
{
    public function index(ListOrdersRequest $request): JsonResponse
    {
        $pattern = $request->likePattern();
        $digits = preg_replace('/\D/', '', (string) $request->search());

        $page = Order::query()
            ->with('factoryCustomer')
            ->withCount('items')
            ->when($pattern, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('order_number', 'ilike', $pattern)
                ->orWhereHas('factoryCustomer', fn (Builder $c) => $c->where('name', 'ilike', $pattern)
                    ->when($digits !== '', fn (Builder $c) => $c->orWhere('phone', 'like', '%'.$digits.'%')))))
            ->when($request->validated('status'), fn (Builder $q, array $statuses) => $q->whereIn('status', $statuses))
            ->when($request->validated('factory_customer_id'), fn (Builder $q, $id) => $q->where('factory_customer_id', (int) $id))
            ->when($request->validated('order_number'), fn (Builder $q, string $n) => $q->where('order_number', mb_strtoupper(trim($n))))
            ->when($request->fromUtc(), fn (Builder $q, $from) => $q->where('created_at', '>=', $from))
            ->when($request->toUtcExclusive(), fn (Builder $q, $to) => $q->where('created_at', '<', $to))
            ->when($request->validated('payment_state'), fn (Builder $q, string $state) => match (OrderPaymentState::from($state)) {
                OrderPaymentState::UNPAID => $q->where('paid_amount', 0)->where('remaining_amount', '>', 0),
                OrderPaymentState::PARTIALLY_PAID => $q->where('paid_amount', '>', 0)->where('remaining_amount', '>', 0),
                // Not a cancelled or rejected order nothing was paid on: it has no payment state (Order::paymentState()).
                OrderPaymentState::PAID => $q->where('remaining_amount', 0)->where('credit_amount', 0)
                    ->whereNot(fn (Builder $q) => $q->where('paid_amount', 0)->whereIn('status', [OrderStatus::CANCELLED, OrderStatus::REJECTED])),
                OrderPaymentState::OVERPAID => $q->where('credit_amount', '>', 0),
            })
            ->when($request->validated('balance'), fn (Builder $q) => $q->where('remaining_amount', '>', 0))
            ->when($request->validated('service_id'), fn (Builder $q, $id) => $q->whereHas('items', fn (Builder $i) => $i->where('service_id', (int) $id)))
            ->when($request->validated('source'), fn (Builder $q, string $s) => $q->where('source', $s))
            ->when($request->validated('attention'), fn (Builder $q, string $category) => OrderAttention::apply($q, $category))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->perPage());

        return ApiResponse::paginated($page, OrderListResource::class);
    }

    /**
     * Operational counts of the factory's orders (Phase 9, G2): per status and
     * per attention category (OrderAttention — the same definitions as the
     * list's ?attention= filter). One query per figure group; no money.
     */
    public function summary(): JsonResponse
    {
        $byStatus = Order::query()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status');

        $attention = [];
        foreach (OrderAttention::CATEGORIES as $category) {
            $attention[$category] = OrderAttention::apply(Order::query(), $category)->count();
        }

        return ApiResponse::success(['summary' => [
            'by_status' => array_combine(
                array_map(fn (OrderStatus $s) => $s->value, OrderStatus::cases()),
                array_map(fn (OrderStatus $s) => (int) ($byStatus[$s->value] ?? 0), OrderStatus::cases()),
            ),
            'attention' => $attention,
        ]]);
    }

    public function store(PlaceOrderRequest $request, PlaceOrder $place): JsonResponse
    {
        $customer = FactoryCustomer::query()->findOrFail((int) $request->validated('factory_customer_id'));

        $order = $place->handle($customer, OrderSource::MANUAL, $request->user(), $request->serviceItems(), [
            'pickup_required' => $request->boolean('pickup_required'),
            'delivery_required' => $request->boolean('delivery_required'),
            'pickup_address' => OrderInput::addressSnapshot($request->validated('pickup_address')),
            'delivery_address' => OrderInput::addressSnapshot($request->validated('delivery_address')),
            'customer_note' => $request->validated('customer_note'),
            'internal_note' => $request->validated('internal_note'),
        ]);

        return ApiResponse::success(['order' => self::present($order)], 'Order created.', 201);
    }

    public function show(Order $order): JsonResponse
    {
        return ApiResponse::success(['order' => self::present($order)]);
    }

    public function update(UpdateOrderRequest $request, Order $order, UpdateOrderDetails $action): JsonResponse
    {
        return ApiResponse::success(['order' => self::present($action->handle($order, $request->user(), $request->details()))], 'Order updated.');
    }

    public function discount(SetDiscountRequest $request, Order $order): JsonResponse
    {
        (new SetOrderDiscount)->handle($order, $request->discountType(), $request->discountValue(), $request->user());

        return ApiResponse::success(['order' => self::present($order->refresh())], 'Discount updated.');
    }

    public static function present(Order $order): OrderDetailResource
    {
        return new OrderDetailResource($order->load(['factory', 'factoryCustomer', 'items', 'statusHistory', 'review']));
    }
}
