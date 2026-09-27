<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Public;

use App\Domain\Pricing\QuoteCalculator;
use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST factories/{factory}/estimate — services and measurements only. The
 * factory is the path; prices, totals and discounts are the server's.
 */
class EstimateRequest extends FormRequest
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
            'discount_type' => ['prohibited'],
            'discount_value' => ['prohibited'],
            'discount_code' => ['prohibited'],
        ];
    }
}
