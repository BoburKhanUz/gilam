<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\District;
use App\Models\Region;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A region with its districts, to choose from; a district is open only when the region is too. @mixin Region */
class PublicRegionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => ['uz' => $this->name_uz, 'ru' => $this->name_ru],
            'districts' => $this->districts->map(fn (District $district) => [
                'id' => $district->id,
                'code' => $district->code,
                'name' => ['uz' => $district->name_uz, 'ru' => $district->name_ru],
                'is_city' => $district->is_city,
                'is_open' => $this->is_open && $district->is_open,
            ]),
        ];
    }
}
