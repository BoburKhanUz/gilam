<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A region as the Super Admin sees it. @mixin Region */
class RegionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => ['uz' => $this->name_uz, 'ru' => $this->name_ru],
            'is_open' => $this->is_open,
            'opened_at' => $this->opened_at?->toIso8601String(),
            'districts_count' => $this->districts_count,
            'open_districts_count' => $this->open_districts_count,
            'factories_count' => $this->ready_factories_count,
            'waiting_count' => $this->waiting_count,
            'districts' => DistrictResource::collection($this->whenLoaded('districts')),
        ];
    }
}
