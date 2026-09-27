<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderWorkflow;
use App\Enums\OrderPaymentState;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order as its customer sees it in their history. Never the factory's
 * internal note or internal customer record. Money: whole UZS.
 *
 * @mixin Order
 */
class CustomerOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'factory' => $this->factory === null ? null : [
                'id' => $this->factory->id,
                'display_name' => $this->factory->display_name,
            ],
            'status' => $this->status->value,
            'pickup_required' => $this->pickup_required,
            'delivery_required' => $this->delivery_required,
            'estimated_total' => $this->estimated_total,
            'final_total' => $this->final_total,
            'paid_amount' => $this->paid_amount,
            'remaining_amount' => $this->remaining_amount,
            'credit_amount' => $this->credit_amount,
            'payment_state' => OrderPaymentState::of($this->payableTotal(), (int) $this->paid_amount)->value,
            'awaiting_final_confirmation' => OrderWorkflow::awaitsFinalConfirmation($this->resource),
            'customer_note' => $this->customer_note,
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}
