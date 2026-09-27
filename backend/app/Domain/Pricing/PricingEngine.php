<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\OrderCalculator;
use App\Enums\DiscountType;

/**
 * The one canonical calculation (docs/architecture/PRICING_ENGINE.md §3–§4):
 * every estimate, final price, quote and preview goes through calculate().
 * Arithmetic primitives and the totals formula live in OrderCalculator;
 * nothing else in the application computes money.
 */
final class PricingEngine
{
    /** @param list<PricingLine> $lines */
    public function calculate(array $lines, ?DiscountType $discountType, ?int $discountValue, int $minimumOrderAmount): CalculationResult
    {
        self::assertValidDiscount($discountType, $discountValue);

        if ($minimumOrderAmount < 0) {
            throw new DomainRuleViolation('A minimum order amount cannot be negative.');
        }

        $priced = array_map(fn (PricingLine $line) => [
            'line' => $line,
            'amount' => OrderCalculator::lineAmount($line->quantity, $line->unitPrice),
        ], array_values($lines));

        $totals = OrderCalculator::totals(
            array_map(fn (array $p) => ['kind' => $p['line']->kind, 'amount' => $p['amount']], $priced),
            $discountType,
            $discountValue,
            $minimumOrderAmount,
        );

        $eligible = $totals->subtotal + $totals->additionalTotal;

        return new CalculationResult($priced, $totals, $minimumOrderAmount,
            $discountType === DiscountType::FIXED && (int) $discountValue > $eligible);
    }

    /**
     * Setting (or previewing) a discount: never above what it may reduce.
     * Fixed: whole UZS ≤ cleaning + extras; percent: 0–10000 basis points.
     */
    public static function assertDiscountFits(?DiscountType $type, ?int $value, int $eligibleBase): void
    {
        self::assertValidDiscount($type, $value);

        if ($type === DiscountType::FIXED && $value > $eligibleBase) {
            throw new DomainRuleViolation("The discount exceeds the discountable amount ({$eligibleBase} UZS: cleaning and extras, never delivery).");
        }
    }

    private static function assertValidDiscount(?DiscountType $type, ?int $value): void
    {
        if ($type === null) {
            if ($value !== null) {
                throw new DomainRuleViolation('A discount value needs a discount type.');
            }

            return;
        }

        if ($value === null || $value < 0 || ($type === DiscountType::PERCENT && $value > 10_000)) {
            throw new DomainRuleViolation('Invalid discount: fixed must be ≥ 0 UZS, percent 0–10000 basis points.');
        }
    }
}
