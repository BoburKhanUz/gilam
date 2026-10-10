<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Public;

use App\Http\Requests\Api\V1\Concerns\ServiceCategoryFilter;
use App\Http\Requests\Api\V1\Organization\ListRequest;

/** GET factories?search=&city=&category_id=&per_page=&page= — browsing without coordinates (Phase 8, G1). */
class ListFactoriesRequest extends ListRequest
{
    use ServiceCategoryFilter;

    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true]),
            'city' => ['sometimes', 'string', 'max:100'],
            ...self::categoryRules(),
        ];
    }

    public function city(): ?string
    {
        $city = trim((string) $this->validated('city'));

        return $city === '' ? null : addcslashes($city, '%_\\');
    }
}
