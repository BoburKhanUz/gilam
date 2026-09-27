<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FactoryCustomer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The factory's own customer record. type/is_registered tell whether it is
 * linked to an app account (by the customer's own action); nothing else about
 * the platform account is exposed. notes are factory-internal. Money: whole
 * UZS, derived from orders.
 *
 * @mixin FactoryCustomer
 */
class FactoryCustomerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'address_line' => $this->address_line,
            'latitude' => $this->latitude === null ? null : (float) $this->latitude,
            'longitude' => $this->longitude === null ? null : (float) $this->longitude,
            'notes' => $this->notes,
            'type' => $this->type()->value,
            'is_registered' => $this->user_id !== null,
            'source' => $this->source->value,
            'status' => $this->status->value,
            'blocked_at' => $this->blocked_at?->toIso8601String(),
            'blocked_reason' => $this->blocked_reason,
            'orders_count' => (int) ($this->orders_count ?? 0),
            'total_billed' => (int) ($this->total_billed ?? 0),
            'total_paid' => (int) ($this->total_paid ?? 0),
            'outstanding' => (int) ($this->outstanding ?? 0),
            'last_order_at' => $this->last_order_at === null ? null : CarbonImmutable::parse($this->last_order_at)->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
