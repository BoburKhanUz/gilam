<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Admin\ReasonRequest;
use App\Http\Requests\Api\V1\Organization\AdvanceStatusRequest;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Staff lifecycle actions (ORDER_MANAGEMENT.md §4); every one goes through ChangeOrderStatus or the pricing actions. */
class OrderWorkflowController extends Controller
{
    public function __construct(private readonly OrderWorkflow $workflow) {}

    public function accept(Request $request, Order $order): JsonResponse
    {
        return $this->respond($this->workflow->accept($order, $request->user()), 'Order accepted.');
    }

    public function reject(ReasonRequest $request, Order $order): JsonResponse
    {
        return $this->respond($this->workflow->reject($order, $request->user(), $request->reason()), 'Order rejected.');
    }

    public function cancel(ReasonRequest $request, Order $order): JsonResponse
    {
        return $this->respond($this->workflow->cancelByStaff($order, $request->user(), $request->reason()), 'Order cancelled.');
    }

    public function advance(AdvanceStatusRequest $request, Order $order): JsonResponse
    {
        return $this->respond($this->workflow->advance($order, $request->user(), $request->targetStatus(), $request->validated('note')), 'Status updated.');
    }

    public function finalize(Request $request, Order $order): JsonResponse
    {
        (new FinalizeOrderPricing)->handle($order, $request->user());

        return $this->respond($order->refresh(), 'Final price calculated.');
    }

    /** Records the customer's acceptance of the final price given by phone or in person (audited). */
    public function confirmFinal(Request $request, Order $order): JsonResponse
    {
        return $this->respond($this->workflow->confirmFinalPrice($order, $request->user()), 'Final price confirmed on the customer\'s behalf.');
    }

    private function respond(Order $order, string $message): JsonResponse
    {
        return ApiResponse::success(['order' => OrderController::present($order)], $message);
    }
}
