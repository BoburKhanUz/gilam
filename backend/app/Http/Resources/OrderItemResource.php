<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order line: its price snapshot, the estimate and the factory's
 * measurement side by side. Money: whole UZS. Staff also see who measured.
 *
 * @mixin OrderItem
 */
class OrderItemResource extends JsonResource
{
    public function __construct($resource, private readonly bool $forStaff = true)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'service_id' => $this->service_id,
            'service_name' => $this->service_name,
            'kind' => $this->kind->value,
            'pricing_unit' => $this->pricing_unit->value,
            'parent_item_id' => $this->parent_item_id,
            'unit_price' => $this->unit_price,
            'estimate' => ['length' => $this->estimated_length, 'width' => $this->estimated_width,
                'quantity' => $this->estimated_quantity, 'amount' => $this->estimated_amount],
            'final' => $this->isMeasured() ? ['length' => $this->final_length, 'width' => $this->final_width,
                'quantity' => $this->final_quantity, 'amount' => $this->final_amount] : null,
            'measured_at' => $this->measured_at?->toIso8601String(),
            'measured_by' => $this->when($this->forStaff, $this->measured_by),
            'notes' => $this->when($this->forStaff, $this->notes),
        ];
    }
}
