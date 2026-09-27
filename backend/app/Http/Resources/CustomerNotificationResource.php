<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One event of the customer's own orders (Phase 8 feed, derived from the
 * status history). Customer-safe: no actors, and a note only as the reason
 * of a cancellation / rejection (same rule as StatusHistoryResource).
 *
 * @mixin OrderStatusHistory
 */
class CustomerNotificationResource extends JsonResource
{
    private const PRICE_EVENTS = ['final_priced', 'final_price_confirmed', 'final_price_declined'];

    public function toArray(Request $request): array
    {
        $event = $this->metadata['event'] ?? 'status_changed';
        $isClosing = in_array($this->to_status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true);

        return [
            'id' => $this->id,
            'event' => $event,
            'status' => $this->to_status->value,
            'previous_status' => $this->from_status?->value,
            'reason' => $isClosing ? $this->note : null,
            'final_total' => in_array($event, self::PRICE_EVENTS, true) ? ($this->metadata['final_total'] ?? null) : null,
            'order' => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'factory' => ['id' => $this->order->factory->id, 'display_name' => $this->order->factory->display_name],
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
