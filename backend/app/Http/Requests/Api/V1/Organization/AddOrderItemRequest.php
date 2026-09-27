<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use App\Http\Requests\Api\V1\Concerns\OrderInput;
use Illuminate\Foundation\Http\FormRequest;

/** POST organization/orders/{order}/items — a service (current price is snapshotted) and its estimate. */
class AddOrderItemRequest extends FormRequest
{
    use MeasurementInput;

    public function rules(): array
    {
        return [
            'service_id' => ['required', 'integer', 'min:1'],
            'parent_item_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            ...self::measurementRules(''),
            ...self::forbiddenMoney(),
            ...OrderInput::prohibited(['service_price_id', 'service_name', 'estimated_amount', 'final_amount']),
        ];
    }
}
