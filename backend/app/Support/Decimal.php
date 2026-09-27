<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Exact decimal <-> scaled integer conversion, so measurements and money are
 * computed with integers only (never floats). Values with more decimals than
 * the target scale are rejected rather than silently rounded.
 */
final class Decimal
{
    /** "12.915" at scale 4 -> 129150 */
    public static function toScaledInt(string|int $value, int $scale): int
    {
        $value = trim((string) $value);

        if (preg_match('/^(\d{1,12})(?:\.(\d+))?$/', $value, $m) !== 1) {
            throw new InvalidArgumentException("Not a non-negative decimal number: [{$value}].");
        }

        $fraction = rtrim($m[2] ?? '', '0');

        if (strlen($fraction) > $scale) {
            throw new InvalidArgumentException("[{$value}] has more than {$scale} decimal places.");
        }

        return (int) ($m[1].str_pad($fraction, $scale, '0'));
    }

    /** 129150 at scale 4 -> "12.9150" */
    public static function fromScaledInt(int $value, int $scale): string
    {
        $digits = str_pad((string) $value, $scale + 1, '0', STR_PAD_LEFT);

        return substr($digits, 0, -$scale).'.'.substr($digits, -$scale);
    }

    /** Integer division rounding half up, for non-negative operands. */
    public static function divideRoundHalfUp(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }

    /** $a * $b, refusing to overflow silently. */
    public static function multiply(int $a, int $b): int
    {
        $product = $a * $b;

        if (! is_int($product)) {
            throw new InvalidArgumentException('Amount out of range.');
        }

        return $product;
    }
}
