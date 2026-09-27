<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Organization;

use App\Http\Requests\Api\V1\Concerns\MeasurementInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST organization/orders/{order}/calculation/preview — measurements the
 * staff are about to record, per order item. Prices come from the items'
 * snapshots; nothing is stored.
 */
class OrderCalculationPreviewRequest extends FormRequest
{
    use MeasurementInput;

    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:100'],
            'items.*' => ['required', 'array'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            ...self::measurementRules('items.*.'),
            ...self::forbiddenMoney('items.*.'),
            ...self::forbiddenMoney(),
        ];
    }

    /** @return array<int, array{length: ?string, width: ?string, quantity: ?string}> keyed by order item id */
    public function measurements(): array
    {
        $measurements = [];

        foreach ($this->validated('items') as $item) {
            $measurements[(int) $item['order_item_id']] = [
                'length' => $item['length'] ?? null,
                'width' => $item['width'] ?? null,
                'quantity' => $item['quantity'] ?? null,
            ];
        }

        return $measurements;
    }
}
