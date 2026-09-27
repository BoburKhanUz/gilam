<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderWorkflow;
use App\Enums\OrderPaymentState;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A row of the factory's order list. Money: whole UZS. @mixin Order */
class OrderListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'source' => $this->source->value,
            'customer' => ['id' => $this->factoryCustomer->id, 'name' => $this->factoryCustomer->name, 'phone' => $this->factoryCustomer->phone],
            'pickup_required' => $this->pickup_required,
            'delivery_required' => $this->delivery_required,
            'estimated_total' => $this->estimated_total,
            'final_total' => $this->final_total,
            'paid_amount' => $this->paid_amount,
            'remaining_amount' => $this->remaining_amount,
            'credit_amount' => $this->credit_amount,
            'payment_state' => OrderPaymentState::of($this->payableTotal(), (int) $this->paid_amount)->value,
            'finally_priced' => $this->isFinallyPriced(),
            'awaiting_final_confirmation' => OrderWorkflow::awaitsFinalConfirmation($this->resource),
            'items_count' => (int) $this->items_count,
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
        ];
    }
}
