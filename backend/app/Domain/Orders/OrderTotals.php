<?php

declare(strict_types=1);

namespace App\Domain\Orders;

/** Whole-UZS totals of an order (estimated or final). */
final readonly class OrderTotals
{
    public function __construct(
        public int $subtotal,
        public int $additionalTotal,
        public int $deliveryTotal,
        public int $discount,
        public int $total,
        public int $minimumAdjustment = 0,
    ) {}

    /** @return array<string, int> order columns for the given prefix ("estimated" / "final") */
    public function toColumns(string $prefix): array
    {
        return [
            "{$prefix}_subtotal" => $this->subtotal,
            "{$prefix}_additional_total" => $this->additionalTotal,
            "{$prefix}_delivery_total" => $this->deliveryTotal,
            "{$prefix}_discount" => $this->discount,
            "{$prefix}_minimum_adjustment" => $this->minimumAdjustment,
            "{$prefix}_total" => $this->total,
        ];
    }
}
