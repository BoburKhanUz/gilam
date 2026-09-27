<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Pricing\QuoteCalculator;
use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use App\Http\Requests\Api\V1\Concerns\OrderInput;
use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST organization/orders — a manual order for one of the factory's own
 * customer records (walk-in or registered). Prices, totals and the factory
 * are the server's.
 */
class PlaceOrderRequest extends FormRequest
{
    use MeasurementInput {
        prepareForValidation as normalizeMeasurements;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeMeasurements();
        $this->replace(OrderInput::normalizeAddressPhones($this->all()));
    }

    public function rules(): array
    {
        return [
            'factory_customer_id' => ['required', 'integer',
                Rule::exists('factory_customers', 'id')->where('factory_id', app(TenantContext::class)->factoryId())->whereNull('deleted_at')],
            'items' => ['required', 'array', 'min:1', 'max:'.QuoteCalculator::MAX_ITEMS],
            'items.*' => ['required', 'array'],
            'items.*.service_id' => ['required', 'integer', 'min:1'],
            ...self::measurementRules('items.*.'),
            ...self::forbiddenMoney('items.*.'),
            ...self::forbiddenMoney(),
            'pickup_required' => ['sometimes', 'boolean'],
            'delivery_required' => ['sometimes', 'boolean'],
            ...OrderInput::addressRules('pickup_address'),
            ...OrderInput::addressRules('delivery_address'),
            'customer_note' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ...OrderInput::prohibited(['discount_type', 'discount_value', 'pickup_address_id', 'delivery_address_id']),
        ];
    }
}
