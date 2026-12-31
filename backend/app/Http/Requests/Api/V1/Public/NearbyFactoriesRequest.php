<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Public;

use Illuminate\Foundation\Http\FormRequest;

/** GET factories/nearby?latitude=&longitude=&radius_km=&district_id= */
class NearbyFactoriesRequest extends FormRequest
{
    public const DEFAULT_RADIUS_KM = 10;

    public const MAX_RADIUS_KM = 50;

    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'numeric', 'between:0.1,'.self::MAX_RADIUS_KM],
            'district_id' => ['sometimes', 'integer', 'exists:districts,id'],
            'limit' => ['sometimes', 'integer', 'between:1,50'],
        ];
    }

    public function latitude(): float
    {
        return (float) $this->validated('latitude');
    }

    public function longitude(): float
    {
        return (float) $this->validated('longitude');
    }

    public function radiusKm(): float
    {
        return (float) $this->validated('radius_km', self::DEFAULT_RADIUS_KM);
    }

    public function districtId(): ?int
    {
        return $this->validated('district_id') === null ? null : (int) $this->validated('district_id');
    }

    public function limit(): int
    {
        return (int) $this->validated('limit', 50);
    }
}
