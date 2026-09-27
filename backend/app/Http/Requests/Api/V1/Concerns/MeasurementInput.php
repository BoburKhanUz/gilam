<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

/**
 * Measurement fields of calculation requests. Decimals should be sent as
 * strings ("3.50"); JSON numbers are converted to their exact shortest
 * decimal text first, so no binary-float value ever reaches the engine.
 * Money is never accepted from the client.
 */
trait MeasurementInput
{
    /** Client-supplied money or ownership is never trusted (docs/architecture/PRICING_ENGINE.md §11). */
    public const FORBIDDEN_MONEY_FIELDS = ['unit_price', 'price', 'amount', 'total', 'subtotal', 'additional_total',
        'delivery_total', 'discount', 'minimum_order_adjustment', 'minimum_order_amount', 'factory_id', 'service_price_id'];

    protected function prepareForValidation(): void
    {
        $this->merge(self::decimalsAsText($this->only(['length', 'width', 'quantity'])));

        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        foreach ($items as $i => $item) {
            if (is_array($item)) {
                $items[$i] = [...$item, ...self::decimalsAsText(array_intersect_key($item, array_flip(['length', 'width', 'quantity'])))];
            }
        }

        $this->merge(['items' => $items]);
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function decimalsAsText(array $values): array
    {
        return array_map(fn ($value) => match (true) {
            is_int($value) => (string) $value,
            is_float($value) => json_encode($value), // shortest exact text, e.g. 3.5 → "3.5"
            default => $value,
        }, $values);
    }

    /** @return array<string, list<mixed>> */
    protected static function measurementRules(string $prefix): array
    {
        return [
            $prefix.'length' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            $prefix.'width' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
            $prefix.'quantity' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,5}(\.\d{1,4})?$/'],
        ];
    }

    /** @return array<string, list<string>> */
    protected static function forbiddenMoney(string $prefix = ''): array
    {
        return array_fill_keys(array_map(fn (string $f) => $prefix.$f, self::FORBIDDEN_MONEY_FIELDS), ['prohibited']);
    }

    public function messages(): array
    {
        return [
            '*.regex' => 'The :attribute must be a positive decimal (sides ≤ 2 decimals, quantity ≤ 4).',
            'items.*.*.regex' => 'The :attribute must be a positive decimal (sides ≤ 2 decimals, quantity ≤ 4).',
            'discount_code.prohibited' => 'Promotion codes are not available yet.',
            '*.prohibited' => 'The :attribute is calculated by the server and cannot be sent.',
            'items.*.*.prohibited' => 'The :attribute is calculated by the server and cannot be sent.',
        ];
    }

    /** @return list<array{service_id: int, length: ?string, width: ?string, quantity: ?string}> */
    public function serviceItems(): array
    {
        return array_map(fn (array $item) => [
            'service_id' => (int) $item['service_id'],
            'length' => $item['length'] ?? null,
            'width' => $item['width'] ?? null,
            'quantity' => $item['quantity'] ?? null,
        ], array_values($this->validated('items')));
    }
}
