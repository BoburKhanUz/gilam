<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Public;

use App\Http\Requests\Api\V1\Organization\ListRequest;

/** GET factories?search=&city=&district_id=&sort=&per_page=&page= — browsing without coordinates (Phase 8, G1). */
class ListFactoriesRequest extends ListRequest
{
    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true]),
            'city' => ['sometimes', 'string', 'max:100'],
            'district_id' => ['sometimes', 'integer', 'exists:districts,id'],
            'sort' => ['sometimes', 'string', 'in:name,price'],
        ];
    }

    public function districtId(): ?int
    {
        return $this->validated('district_id') === null ? null : (int) $this->validated('district_id');
    }

    public function cheapestFirst(): bool
    {
        return $this->validated('sort') === 'price';
    }

    public function city(): ?string
    {
        $city = trim((string) $this->validated('city'));

        return $city === '' ? null : addcslashes($city, '%_\\');
    }
}
