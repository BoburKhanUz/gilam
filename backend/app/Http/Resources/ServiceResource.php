<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Service */
class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            // Both names: the organization app shows a mapping even after the category is deactivated.
            'category' => $this->category === null ? null : [
                'id' => $this->category->id,
                'code' => $this->category->code,
                'name_uz' => $this->category->name_uz,
                'name_ru' => $this->category->name_ru,
                'icon_key' => $this->category->icon_key,
                'is_active' => $this->category->is_active,
            ],
            'name' => $this->name,
            'description' => $this->description,
            'kind' => $this->kind->value,
            'pricing_unit' => $this->pricing_unit->value,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
            'current_price' => $this->currentPrice === null ? null : new ServicePriceResource($this->currentPrice),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
