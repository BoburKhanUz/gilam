<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Pricing\QuoteCalculator;
use App\Enums\DiscountType;
use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST organization/pricing/preview — a quote at the factory's current
 * prices, optionally with a discount. The factory is the caller's tenant.
 */
class PricingPreviewRequest extends FormRequest
{
    use MeasurementInput;

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.QuoteCalculator::MAX_ITEMS],
            'items.*' => ['required', 'array'],
            'items.*.service_id' => ['required', 'integer', 'min:1'],
            ...self::measurementRules('items.*.'),
            ...self::forbiddenMoney('items.*.'),
            ...self::forbiddenMoney(),
            'discount_type' => ['sometimes', 'nullable', Rule::enum(DiscountType::class), 'required_with:discount_value'],
            'discount_value' => ['sometimes', 'nullable', 'integer', 'min:0', 'required_with:discount_type'],
            'discount_code' => ['prohibited'],
        ];
    }

    public function discountType(): ?DiscountType
    {
        $type = $this->validated('discount_type');

        return $type === null ? null : DiscountType::from($type);
    }

    public function discountValue(): ?int
    {
        $value = $this->validated('discount_value');

        return $value === null ? null : (int) $value;
    }
}
