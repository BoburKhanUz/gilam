<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\OrderStatus;
use App\Models\OrderStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One status-history row. Staff see actor and every note; customers see the
 * status, the time, the event, and only the reason of a cancellation or
 * rejection (other notes are operational).
 *
 * @mixin OrderStatusHistory
 */
class StatusHistoryResource extends JsonResource
{
    public function __construct($resource, private readonly bool $forStaff = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $isClosing = in_array($this->to_status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true);

        return [
            'from_status' => $this->from_status?->value,
            'to_status' => $this->to_status->value,
            'event' => $this->metadata['event'] ?? 'status_changed',
            'note' => $this->forStaff || $isClosing ? $this->note : null,
            'actor_role' => $this->metadata['actor_role'] ?? null,
            'changed_by' => $this->when($this->forStaff, $this->changed_by),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
