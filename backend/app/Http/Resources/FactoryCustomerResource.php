<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FactoryCustomer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The factory's own customer record. is_registered tells whether the customer
 * ordered through the app (linked by their own action); nothing else about
 * the platform account is exposed. Money: whole UZS.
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
            'notes' => $this->notes,
            'is_registered' => $this->user_id !== null,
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
