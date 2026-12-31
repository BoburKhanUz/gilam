<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\ReviewOrder;
use App\Domain\Orders\StaffActions;
use App\Models\Order;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order with items, totals, payment position and history. The customer
 * variant never contains the internal note, staff actors, the factory's
 * customer record or operational notes. Money: whole UZS. The staff variant
 * carries `staff_actions` for the signed-in member (Phase 9, G4).
 *
 * @mixin Order
 */
class OrderDetailResource extends JsonResource
{
    public function __construct($resource, private readonly bool $forStaff = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $totals = fn (string $p) => $this->{"{$p}_total"} === null ? null : [
            'subtotal' => $this->{"{$p}_subtotal"}, 'additional_total' => $this->{"{$p}_additional_total"},
            'delivery_total' => $this->{"{$p}_delivery_total"}, 'discount' => $this->{"{$p}_discount"},
            'minimum_order_adjustment' => $this->{"{$p}_minimum_adjustment"}, 'total' => $this->{"{$p}_total"},
        ];

        return [
            'id' => $this->id,
            'order_number' => $this->order_number,
            'status' => $this->status->value,
            'source' => $this->source->value,
            'factory' => ['id' => $this->factory->id, 'display_name' => $this->factory->display_name, 'phone' => $this->factory->phone],
            'customer' => $this->when($this->forStaff, fn () => [
                'id' => $this->factoryCustomer->id,
                'name' => $this->factoryCustomer->name,
                'phone' => $this->factoryCustomer->phone,
                'type' => $this->factoryCustomer->type()->value,
                'status' => $this->factoryCustomer->status->value,
            ]),
            'pickup_required' => $this->pickup_required,
            'delivery_required' => $this->delivery_required,
            'pickup_address' => $this->pickup_address,
            'delivery_address' => $this->delivery_address,
            'customer_note' => $this->customer_note,
            'internal_note' => $this->when($this->forStaff, $this->internal_note),
            'discount' => $this->discount_type === null ? null : ['type' => $this->discount_type->value, 'value' => $this->discount_value],
            'minimum_order_amount' => $this->minimum_order_amount,
            'estimated' => $totals('estimated'),
            'final' => $totals('final'),
            'difference' => $this->final_total === null ? null : $this->final_total - $this->estimated_total,
            'final_priced_at' => $this->final_priced_at?->toIso8601String(),
            'final_confirmed_at' => $this->final_confirmed_at?->toIso8601String(),
            'awaiting_final_confirmation' => OrderWorkflow::awaitsFinalConfirmation($this->resource),
            'customer_actions' => $this->when(! $this->forStaff, fn () => [
                'can_cancel' => OrderWorkflow::customerMayCancel($this->resource),
                'cancel_declines_final_price' => OrderWorkflow::awaitsFinalConfirmation($this->resource),
                'can_confirm_final' => OrderWorkflow::awaitsFinalConfirmation($this->resource),
                'can_review' => ReviewOrder::customerMayReview($this->resource),
            ]),
            'staff_actions' => $this->when($this->forStaff && app(TenantContext::class)->hasFactory(),
                fn () => StaffActions::for($this->resource, app(TenantContext::class)->membership())),
            'payment' => [
                'payable_total' => $this->payableTotal(),
                'paid_amount' => $this->paid_amount,
                'remaining_amount' => $this->remaining_amount,
                'credit_amount' => $this->credit_amount,
                'state' => $this->paymentState()?->value,
            ],
            'review' => $this->review === null ? null : [
                'rating' => $this->review->rating,
                'created_at' => $this->review->created_at?->toIso8601String(),
            ],
            'items' => $this->items->map(fn ($item) => new OrderItemResource($item, $this->forStaff))->values(),
            'history' => $this->statusHistory->map(fn ($row) => new StatusHistoryResource($row, $this->forStaff))->values(),
            'allowed_transitions' => array_map(fn ($s) => $s->value, $this->status->allowedTransitions()),
            'created_by' => $this->when($this->forStaff, $this->created_by),
            'created_at' => $this->created_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
        ];
    }
}
