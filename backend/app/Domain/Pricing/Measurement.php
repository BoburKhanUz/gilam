<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\OrderCalculator;
use App\Enums\PricingUnit;
use App\Support\Decimal;
use InvalidArgumentException;

/**
 * The one set of measurement rules (docs/architecture/PRICING_ENGINE.md §5),
 * used by quotes, order items, measurements and previews.
 *
 *   sqm:   length + width (≤ 2 decimals, 0.01–100.00 m each) → exact area,
 *          or an area as quantity (≤ 4 decimals, 0.0001–10,000 m²)
 *   piece: whole quantity 1–10,000 (default 1)
 *   fixed: quantity is always 1
 */
final class Measurement
{
    public const MAX_SIDE = '100.00';

    public const MAX_AREA = '10000.0000';

    public const MAX_PIECES = 10_000;

    /** @return array{0: ?string, 1: ?string, 2: string} [length, width, quantity] */
    public static function normalize(PricingUnit $unit, ?string $length, ?string $width, ?string $quantity): array
    {
        try {
            return match ($unit) {
                PricingUnit::SQM => match (true) {
                    $length !== null && $width !== null => self::fromSides($length, $width),
                    $length === null && $width === null && $quantity !== null => [null, null, self::area($quantity)],
                    default => throw new DomainRuleViolation('Give both length and width, or an area.'),
                },
                PricingUnit::PIECE => [null, null, self::pieces($quantity ?? '1')],
                PricingUnit::FIXED => [null, null, self::fixed($length, $width, $quantity)],
            };
        } catch (InvalidArgumentException $e) {
            // Malformed, negative or over-precise numbers are a rule violation (422), never a crash.
            throw new DomainRuleViolation('Invalid measurement: '.$e->getMessage());
        }
    }

    /** @return array{0: string, 1: string, 2: string} */
    private static function fromSides(string $length, string $width): array
    {
        foreach (['length' => $length, 'width' => $width] as $name => $side) {
            $scaled = Decimal::toScaledInt($side, OrderCalculator::LENGTH_SCALE);

            if ($scaled <= 0 || $scaled > Decimal::toScaledInt(self::MAX_SIDE, OrderCalculator::LENGTH_SCALE)) {
                throw new DomainRuleViolation("The {$name} must be between 0.01 and ".self::MAX_SIDE.' m.');
            }
        }

        $length = Decimal::fromScaledInt(Decimal::toScaledInt($length, OrderCalculator::LENGTH_SCALE), OrderCalculator::LENGTH_SCALE);
        $width = Decimal::fromScaledInt(Decimal::toScaledInt($width, OrderCalculator::LENGTH_SCALE), OrderCalculator::LENGTH_SCALE);

        return [$length, $width, OrderCalculator::area($length, $width)];
    }

    private static function area(string $quantity): string
    {
        $scaled = Decimal::toScaledInt($quantity, OrderCalculator::QUANTITY_SCALE);

        if ($scaled <= 0 || $scaled > Decimal::toScaledInt(self::MAX_AREA, OrderCalculator::QUANTITY_SCALE)) {
            throw new DomainRuleViolation('The area must be between 0.0001 and '.self::MAX_AREA.' m².');
        }

        return Decimal::fromScaledInt($scaled, OrderCalculator::QUANTITY_SCALE);
    }

    private static function pieces(string $quantity): string
    {
        if (preg_match('/^[1-9]\d{0,4}$/', $quantity) !== 1 || (int) $quantity > self::MAX_PIECES) {
            throw new DomainRuleViolation('Pieces must be a whole number from 1 to '.self::MAX_PIECES.'.');
        }

        return $quantity;
    }

    private static function fixed(?string $length, ?string $width, ?string $quantity): string
    {
        if ($length !== null || $width !== null || ($quantity !== null && Decimal::toScaledInt($quantity, 0) !== 1)) {
            throw new DomainRuleViolation('A fixed-price service takes no measurement.');
        }

        return '1';
    }
}
