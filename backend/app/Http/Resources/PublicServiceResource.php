<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** An active service with its current price, as the public sees it. @mixin Service */
class PublicServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'description' => $this->description,
            'kind' => $this->kind->value,
            'pricing_unit' => $this->pricing_unit->value,
            'price' => $this->currentPrice?->amount,
        ];
    }
}
