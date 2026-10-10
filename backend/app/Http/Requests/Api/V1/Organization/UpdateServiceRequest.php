<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use App\Models\Service;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * PATCH organization/services/{service}: name, description and the catalogue
 * category (`category_id`: an active category, or null to unlist; the
 * current one is accepted even if deactivated since, so resending an
 * unchanged form works). kind and pricing_unit are fixed (they define what
 * the price means); activation and price have their own endpoints.
 */
class UpdateServiceRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'category_id' => ['sometimes', 'nullable', 'integer', Rule::exists('service_categories', 'id')
                ->where(fn (Builder $q) => $q->where('is_active', true)->orWhere('id', $this->currentCategoryId()))],
            ...self::prohibit(['id', 'factory_id', 'kind', 'pricing_unit', 'is_active', 'sort_order', 'price',
                'created_by', 'updated_by', 'deleted_by']),
        ];
    }

    private function currentCategoryId(): int
    {
        $service = $this->route('service');

        return $service instanceof Service ? (int) $service->category_id : 0;
    }
}
