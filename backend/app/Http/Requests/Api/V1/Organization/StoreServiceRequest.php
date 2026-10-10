<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Http\Requests\Api\V1\Concerns\FactoryFieldRules;
use App\Http\Requests\Api\V1\Concerns\NormalizesContactInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST organization/services (an initial price additionally needs
 * pricing.manage). `category_id`: an active platform catalogue category, or
 * null / absent for a service the customer catalogue does not list.
 */
class StoreServiceRequest extends FormRequest
{
    use NormalizesContactInput;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', Rule::enum(ServiceKind::class)],
            'pricing_unit' => ['required', Rule::enum(PricingUnit::class)],
            'is_active' => ['sometimes', 'boolean'],
            'category_id' => ['sometimes', 'nullable', 'integer', Rule::exists('service_categories', 'id')->where('is_active', true)],
            'price' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:'.FactoryFieldRules::MAX_MONEY],
            ...self::prohibit(['id', 'factory_id', 'sort_order', 'created_by', 'updated_by', 'deleted_by']),
        ];
    }

    public function initialPrice(): ?int
    {
        $price = $this->validated('price');

        return $price === null ? null : (int) $price;
    }
}
