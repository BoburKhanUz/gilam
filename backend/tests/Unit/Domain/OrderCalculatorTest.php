<?php

namespace Tests\Unit\Domain;

use App\Domain\Orders\OrderCalculator;
use App\Enums\DiscountType;
use App\Enums\ServiceKind;
use App\Support\Decimal;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Pure integer arithmetic — no database, no floats. */
class OrderCalculatorTest extends TestCase
{
    public function test_financial_gate_cases(): void
    {
        $this->assertSame('12.0000', OrderCalculator::area('3', '4'));
        $this->assertSame(144_000, OrderCalculator::lineAmount('12', 12_000));
        $this->assertSame('12.9150', OrderCalculator::area('3.15', '4.10'));
        $this->assertSame(154_980, OrderCalculator::lineAmount('12.915', 12_000));

        $totals = OrderCalculator::totals([
            ['kind' => ServiceKind::MAIN, 'amount' => 154_980],
            ['kind' => ServiceKind::ADDITIONAL, 'amount' => 20_000],
            ['kind' => ServiceKind::DELIVERY, 'amount' => 15_000],
        ], null, null);

        $this->assertSame(189_980, $totals->total);
        $this->assertSame(89_980, $totals->total - 100_000);
        $this->assertSame(0, $totals->total - 189_980);
    }

    public static function roundingCases(): array
    {
        return [
            'exact' => ['12.9150', 12_000, 154_980],
            'half rounds up' => ['0.0005', 1_000, 1],       // 0.5 UZS → 1
            'below half rounds down' => ['0.0004', 1_000, 0], // 0.4 UZS → 0
            'fine area' => ['12.9465', 12_000, 155_358],       // 3.15 × 4.11
            'large' => ['9999.9999', 99_999, 999_989_990],     // 999,990,000 − 9.9999
        ];
    }

    #[DataProvider('roundingCases')]
    public function test_line_amounts_round_half_up_once(string $quantity, int $price, int $expected): void
    {
        $this->assertSame($expected, OrderCalculator::lineAmount($quantity, $price));
    }

    public function test_discounts(): void
    {
        $this->assertSame(0, OrderCalculator::discount(null, null, 100_000));
        $this->assertSame(5_000, OrderCalculator::discount(DiscountType::FIXED, 5_000, 100_000));
        $this->assertSame(100_000, OrderCalculator::discount(DiscountType::FIXED, 250_000, 100_000));
        $this->assertSame(16_400, OrderCalculator::discount(DiscountType::PERCENT, 1_000, 164_000));
        $this->assertSame(1_667, OrderCalculator::discount(DiscountType::PERCENT, 1_667, 10_000)); // 16.67 %
    }

    public function test_precision_is_never_silently_dropped(): void
    {
        $this->expectException(InvalidArgumentException::class);
        OrderCalculator::area('3.155', '4.10'); // lengths have centimetre precision
    }

    public function test_decimal_parsing_rejects_floats_notation_and_negatives(): void
    {
        foreach (['-1', '1e3', '1,5', 'abc', ''] as $bad) {
            try {
                Decimal::toScaledInt($bad, 4);
                $this->fail("Accepted [{$bad}].");
            } catch (InvalidArgumentException) {
            }
        }

        $this->assertSame(129_150, Decimal::toScaledInt('12.915', 4));
        $this->assertSame(129_150, Decimal::toScaledInt('12.91500', 4)); // trailing zeros are fine
        $this->assertSame('0.0050', Decimal::fromScaledInt(50, 4));
    }

    public function test_overflow_is_refused_instead_of_becoming_a_float(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Decimal::multiply(PHP_INT_MAX, 2);
    }
}
