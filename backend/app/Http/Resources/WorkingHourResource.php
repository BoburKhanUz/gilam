<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FactoryWorkingHour;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FactoryWorkingHour */
class WorkingHourResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'day_of_week' => $this->day_of_week,
            'opens_at' => $this->opens_at === null ? null : substr((string) $this->opens_at, 0, 5),
            'closes_at' => $this->closes_at === null ? null : substr((string) $this->closes_at, 0, 5),
            'is_closed' => $this->is_closed,
        ];
    }
}
