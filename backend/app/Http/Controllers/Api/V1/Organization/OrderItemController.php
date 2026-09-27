<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Orders\RemoveOrderItem;
use App\Domain\Orders\UpdateItemEstimate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\AddOrderItemRequest;
use App\Http\Requests\Api\V1\Organization\MeasurementRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Service;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Items of an order: {item} must belong to {order} (else 404); money always from the pricing engine. */
class OrderItemController extends Controller
{
    public function store(AddOrderItemRequest $request, Order $order): JsonResponse
    {
        $service = Service::query()->find((int) $request->validated('service_id'))
            ?? throw new DomainRuleViolation('This service is not offered by the order\'s factory.');
        $parentId = $request->validated('parent_item_id');
        $parent = $parentId === null ? null : $this->item($order, (string) $parentId);

        (new AddOrderItem)->handle($order, $service, $request->validated('length'), $request->validated('width'),
            $request->validated('quantity'), $parent, by: $request->user());

        return ApiResponse::success(['order' => OrderController::present($order->refresh())], 'Item added.', 201);
    }

    public function update(MeasurementRequest $request, Order $order, string $item): JsonResponse
    {
        [$length, $width, $quantity] = $request->measurement();
        (new UpdateItemEstimate)->handle($this->item($order, $item), $length, $width, $quantity, $request->user());

        return ApiResponse::success(['order' => OrderController::present($order->refresh())], 'Estimate updated.');
    }

    public function destroy(Request $request, Order $order, string $item): JsonResponse
    {
        (new RemoveOrderItem)->handle($this->item($order, $item), $request->user());

        return ApiResponse::success(['order' => OrderController::present($order->refresh())], 'Item removed.');
    }

    public function measure(MeasurementRequest $request, Order $order, string $item): JsonResponse
    {
        [$length, $width, $quantity] = $request->measurement();
        (new RecordMeasurement)->handle($this->item($order, $item), $request->user(), $length, $width, $quantity);

        return ApiResponse::success(['order' => OrderController::present($order->refresh())], 'Measurement recorded.');
    }

    private function item(Order $order, string $id): OrderItem
    {
        return $order->items()->whereKey(ctype_digit($id) ? (int) $id : 0)->firstOrFail();
    }
}
