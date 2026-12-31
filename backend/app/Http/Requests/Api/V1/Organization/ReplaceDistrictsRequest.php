<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PUT organization/settings/districts — the whole list; empty = serves no district. */
class ReplaceDistrictsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'district_ids' => ['present', 'array', 'max:250'],
            'district_ids.*' => ['integer', 'distinct', Rule::exists('districts', 'id')],
        ];
    }

    /** @return list<int> */
    public function districtIds(): array
    {
        return array_map(intval(...), array_values($this->validated('district_ids')));
    }
}
