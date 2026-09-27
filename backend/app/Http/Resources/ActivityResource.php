<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One event of the factory's orders (Phase 9 activity feed, derived from the
 * status history). Staff view: notes as on the order detail; the actor as
 * role + name.
 *
 * @mixin OrderStatusHistory
 */
class ActivityResource extends JsonResource
{
    private const PRICE_EVENTS = ['final_priced', 'final_price_confirmed', 'final_price_declined'];

    public function toArray(Request $request): array
    {
        $event = $this->metadata['event'] ?? 'status_changed';

        return [
            'id' => $this->id,
            'event' => $event,
            'status' => $this->to_status->value,
            'previous_status' => $this->from_status?->value,
            'note' => $this->note,
            'final_total' => in_array($event, self::PRICE_EVENTS, true) ? ($this->metadata['final_total'] ?? null) : null,
            'actor' => [
                'role' => $this->metadata['actor_role'] ?? null,
                'name' => $this->changedBy?->name,
            ],
            'order' => [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'customer_name' => $this->order->factoryCustomer->name,
            ],
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
