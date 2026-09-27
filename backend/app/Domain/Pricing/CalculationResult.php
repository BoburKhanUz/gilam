<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Orders\OrderTotals;

/**
 * An immutable calculation: priced lines + totals. toArray() is THE
 * breakdown format of the API (docs/architecture/PRICING_ENGINE.md §11).
 */
final readonly class CalculationResult
{
    /** @param list<array{line: PricingLine, amount: int}> $lines */
    public function __construct(
        public array $lines,
        public OrderTotals $totals,
        public int $minimumOrderAmount,
        public bool $discountCapped,
    ) {}

    public function amountFor(int $orderItemId): ?int
    {
        foreach ($this->lines as $priced) {
            if ($priced['line']->orderItemId === $orderItemId) {
                return $priced['amount'];
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'lines' => array_map(fn (array $priced) => array_filter([
                'order_item_id' => $priced['line']->orderItemId,
                'service_id' => $priced['line']->serviceId,
                'service_name' => $priced['line']->serviceName,
                'kind' => $priced['line']->kind->value,
                'pricing_unit' => $priced['line']->pricingUnit->value,
                'length' => $priced['line']->length,
                'width' => $priced['line']->width,
                'quantity' => $priced['line']->quantity,
                'unit_price' => $priced['line']->unitPrice,
                'amount' => $priced['amount'],
                'measurement_source' => $priced['line']->measurementSource,
            ], fn ($value, string $key) => $value !== null || in_array($key, ['length', 'width'], true), ARRAY_FILTER_USE_BOTH), $this->lines),
            'subtotal' => $this->totals->subtotal,
            'additional_total' => $this->totals->additionalTotal,
            'delivery_total' => $this->totals->deliveryTotal,
            'discount' => $this->totals->discount,
            'discount_capped' => $this->discountCapped,
            'minimum_order_amount' => $this->minimumOrderAmount,
            'minimum_order_adjustment' => $this->totals->minimumAdjustment,
            'total' => $this->totals->total,
        ];
    }
}
