<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\OrderInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * PATCH organization/orders/{order} — fulfilment, addresses, the customer
 * of a manual order, internal note. What may change when:
 * ORDER_MANAGEMENT.md §5 (enforced by UpdateOrderDetails).
 */
class UpdateOrderRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->replace(OrderInput::normalizeAddressPhones($this->all()));
    }

    public function rules(): array
    {
        return [
            'pickup_required' => ['sometimes', 'boolean'],
            'delivery_required' => ['sometimes', 'boolean'],
            ...OrderInput::addressRules('pickup_address'),
            ...OrderInput::addressRules('delivery_address'),
            'internal_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'factory_customer_id' => ['sometimes', 'integer', 'min:1'],
            ...OrderInput::prohibited(['customer_note', 'items', 'discount_type', 'discount_value', 'unit_price', 'amount',
                'total', 'subtotal', 'pickup_address_id', 'delivery_address_id']),
        ];
    }

    /** @return array<string, mixed> */
    public function details(): array
    {
        $data = $this->validated();

        foreach (['pickup_address', 'delivery_address'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = OrderInput::addressSnapshot($data[$field]);
            }
        }

        return $data;
    }
}
