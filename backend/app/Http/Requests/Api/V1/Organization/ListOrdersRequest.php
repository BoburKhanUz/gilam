<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Enums\OrderPaymentState;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/**
 * ?search=&status=&factory_customer_id=&order_number=&from=&to=&payment_state=
 * &balance=outstanding&service_id=&source=&per_page=&page=
 * status accepts one value or a comma-separated list.
 */
class ListOrdersRequest extends ListRequest
{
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
        ];
    }

    /** Start of the business-timezone day, in UTC. */
    public function fromUtc(): ?CarbonImmutable
    {
        $from = $this->validated('from');

        return $from === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $from, (string) config('platform.business_timezone'))->utc();
    }

    /** Start of the day after `to` (exclusive bound), in UTC. */
    public function toUtcExclusive(): ?CarbonImmutable
    {
        $to = $this->validated('to');

        return $to === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $to, (string) config('platform.business_timezone'))->addDay()->utc();
    }
}
