<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ServicePrice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One row of a service's price history. amount: whole UZS. @mixin ServicePrice */
class ServicePriceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'effective_from' => $this->effective_from?->toIso8601String(),
            'effective_to' => $this->effective_to?->toIso8601String(),
            'is_current' => $this->effective_to === null,
            'created_by' => $this->created_by,
        ];
    }
}
