<?php

declare(strict_types=1);

namespace App\Domain\Orders;

use App\Enums\DiscountType;
use App\Enums\ServiceKind;
use App\Support\Decimal;

/**
 * The order arithmetic (docs/database/DATABASE_DESIGN.md §8). Pure and
 * integer-only; mirrored by CHECK constraints in the database.
 *
 *   area       = length × width                       (exact, 4 decimals)
 *   amount     = round_half_up(quantity × unit_price) (whole UZS)
 *   discount   = fixed: min(value, subtotal + additional)
 *                percent: round_half_up((subtotal + additional) × bp / 10000)
 *   adjustment = max(0, minimum − (subtotal + additional − discount)) when there is a service line
 *   total      = subtotal + additional + delivery − discount + adjustment
 * Composed by App\Domain\Pricing\PricingEngine (docs/architecture/PRICING_ENGINE.md).
 */
final class OrderCalculator
{
    public const LENGTH_SCALE = 2;

    public const QUANTITY_SCALE = 4;

    /** "3.15" × "4.10" = "12.9150" m² */
    public static function area(string $length, string $width): string
    {
        return Decimal::fromScaledInt(
            Decimal::multiply(Decimal::toScaledInt($length, self::LENGTH_SCALE), Decimal::toScaledInt($width, self::LENGTH_SCALE)),
            self::QUANTITY_SCALE,
        );
    }

    /** "12.9150" × 12,000 = 154,980 */
    public static function lineAmount(string $quantity, int $unitPrice): int
    {
        return Decimal::divideRoundHalfUp(
            Decimal::multiply(Decimal::toScaledInt($quantity, self::QUANTITY_SCALE), $unitPrice),
            10 ** self::QUANTITY_SCALE,
        );
    }

    public static function discount(?DiscountType $type, ?int $value, int $discountableBase): int
    {
        return match ($type) {
            null => 0,
            DiscountType::FIXED => min((int) $value, $discountableBase),
            DiscountType::PERCENT => Decimal::divideRoundHalfUp(Decimal::multiply($discountableBase, (int) $value), 10_000),
        };
    }

    /** @param iterable<array{kind: ServiceKind, amount: int}> $lines */
    public static function totals(iterable $lines, ?DiscountType $discountType, ?int $discountValue, int $minimumOrderAmount = 0): OrderTotals
    {
        $sums = [ServiceKind::MAIN->value => 0, ServiceKind::ADDITIONAL->value => 0, ServiceKind::DELIVERY->value => 0];
        $serviceLines = 0;

        foreach ($lines as $line) {
            $sums[$line['kind']->value] += $line['amount'];
            $serviceLines += $line['kind'] === ServiceKind::DELIVERY ? 0 : 1;
        }

        $subtotal = $sums[ServiceKind::MAIN->value];
        $additional = $sums[ServiceKind::ADDITIONAL->value];
        $delivery = $sums[ServiceKind::DELIVERY->value];
        $discount = self::discount($discountType, $discountValue, $subtotal + $additional);
        $adjustment = self::minimumAdjustment($minimumOrderAmount, $subtotal + $additional - $discount, $serviceLines > 0);

        return new OrderTotals($subtotal, $additional, $delivery, $discount, $subtotal + $additional + $delivery - $discount + $adjustment, $adjustment);
    }

    /** Tops the service charge (cleaning + extras − discount, never delivery) up to the minimum. */
    public static function minimumAdjustment(int $minimumOrderAmount, int $serviceCharge, bool $hasServiceLines): int
    {
        return $hasServiceLines ? max(0, $minimumOrderAmount - $serviceCharge) : 0;
    }
}
