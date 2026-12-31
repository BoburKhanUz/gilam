<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\District;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A district as the Super Admin sees it; `is_open` is its own switch. @mixin District */
class DistrictResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'region_id' => $this->region_id,
            'code' => $this->code,
            'name' => ['uz' => $this->name_uz, 'ru' => $this->name_ru],
            'is_city' => $this->is_city,
            'is_center' => $this->is_center,
            'is_open' => $this->is_open,
            'opened_at' => $this->opened_at?->toIso8601String(),
            'required_factories' => $this->required_factories,
            'factories_count' => $this->ready_factories_count,
            'waiting_count' => $this->waiting_count,
        ];
    }
}
