<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use Illuminate\Foundation\Http\FormRequest;

/** PUT organization/services/order — service ids in their new display order. */
class ReorderServicesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'service_ids' => ['required', 'array', 'min:1', 'max:500'],
            'service_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
    }

    /** @return list<int> */
    public function serviceIds(): array
    {
        return array_map('intval', array_values($this->validated('service_ids')));
    }
}
