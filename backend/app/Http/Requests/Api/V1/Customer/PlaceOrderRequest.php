<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Customer;

use App\Domain\Pricing\QuoteCalculator;
use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use App\Http\Requests\Api\V1\Concerns\OrderInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST customer/factories/{factory}/orders — services, measurements,
 * fulfilment with the customer's own address ids, a note. Everything else
 * (prices, totals, status, customer, factory, internal fields) → 422.
 */
class PlaceOrderRequest extends FormRequest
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
            'pickup_required' => ['sometimes', 'boolean'],
            'delivery_required' => ['sometimes', 'boolean'],
            'pickup_address_id' => ['required_if_accepted:pickup_required', 'nullable', 'integer', 'min:1'],
            'delivery_address_id' => ['required_if_accepted:delivery_required', 'nullable', 'integer', 'min:1'],
            'customer_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            ...OrderInput::prohibited(['factory_customer_id', 'internal_note', 'pickup_address', 'delivery_address',
                'discount_type', 'discount_value', 'discount_code']),
        ];
    }
}
