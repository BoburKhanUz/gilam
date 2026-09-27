<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Domain\Orders\OrderAttention;
use App\Enums\OrderPaymentState;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use Illuminate\Validation\Rule;

/**
 * ?search=&status=&factory_customer_id=&order_number=&from=&to=&payment_state=
 * &balance=outstanding&service_id=&source=&attention=&per_page=&page=
 * status accepts one value or a comma-separated list.
 */
class ListOrdersRequest extends ListRequest
{
    use BusinessDateRange;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('status'))) {
            $this->merge(['status' => array_values(array_filter(explode(',', $this->input('status'))))]);
        }
    }

    public function rules(): array
    {
        return [
            ...array_diff_key(parent::rules(), ['status' => true]),
            'status' => ['sometimes', 'array', 'max:12'],
            'status.*' => [Rule::enum(OrderStatus::class)],
            'factory_customer_id' => ['sometimes', 'integer', 'min:1'],
            'order_number' => ['sometimes', 'string', 'max:32'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'payment_state' => ['sometimes', Rule::enum(OrderPaymentState::class)],
            'balance' => ['sometimes', 'in:outstanding'],
            'service_id' => ['sometimes', 'integer', 'min:1'],
            'source' => ['sometimes', Rule::enum(OrderSource::class)],
            'attention' => ['sometimes', Rule::in(OrderAttention::CATEGORIES)],
        ];
    }
}
