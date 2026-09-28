<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Organization;

use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\RecordRefund;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organization\RecordPaymentRequest;
use App\Http\Requests\Api\V1\Organization\RecordRefundRequest;
use App\Http\Resources\PaymentResource;
use App\Http\Responses\ApiResponse;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

/** Payments of one order: RecordPayment, and refunds of its credit through RecordRefund (Phase 10). */
class OrderPaymentController extends Controller
{
    public function index(Order $order): JsonResponse
    {
        return ApiResponse::success(['payments' => PaymentResource::collection($order->payments()->with('order')->get())]);
    }

    public function store(RecordPaymentRequest $request, Order $order, RecordPayment $record): JsonResponse
    {
        $payment = $record->handle($order, (int) $request->validated('amount'), PaymentMethod::from($request->validated('method')),
            $request->user(), $request->validated('reference'), $request->validated('notes'));

        return ApiResponse::success([
            'payment' => new PaymentResource($payment->load('order')),
            'order' => OrderController::present($order->refresh()),
        ], 'Payment recorded.', 201);
    }

    public function refund(RecordRefundRequest $request, Order $order, RecordRefund $record): JsonResponse
    {
        $payment = $record->handle($order, (int) $request->validated('amount'), PaymentMethod::from($request->validated('method')),
            $request->user(), $request->validated('reference'), $request->validated('notes'));

        return ApiResponse::success([
            'payment' => new PaymentResource($payment->load('order')),
            'order' => OrderController::present($order->refresh()),
        ], 'Refund recorded.', 201);
    }
}
