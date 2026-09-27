<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH organization/services/{service}: name and description. kind and
 * pricing_unit are fixed (they define what the price means); activation and
 * price have their own endpoints.
 */
class UpdateServiceRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...self::prohibit(['id', 'factory_id', 'kind', 'pricing_unit', 'is_active', 'sort_order', 'price',
                'created_by', 'updated_by', 'deleted_by']),
        ];
    }
}
