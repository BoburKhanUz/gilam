<?php

namespace Tests\Unit\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Pricing\Measurement;
use App\Enums\PricingUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MeasurementTest extends TestCase
{
    public function test_square_metres_from_sides_are_exact(): void
    {
        $this->assertSame(['3.50', '2.10', '7.3500'], Measurement::normalize(PricingUnit::SQM, '3.5', '2.1', null));
        $this->assertSame(['3.15', '4.10', '12.9150'], Measurement::normalize(PricingUnit::SQM, '3.15', '4.10', null));
        $this->assertSame(['0.01', '0.01', '0.0001'], Measurement::normalize(PricingUnit::SQM, '0.01', '0.01', null), 'very small');
        $this->assertSame(['100.00', '100.00', '10000.0000'], Measurement::normalize(PricingUnit::SQM, '100', '100', null), 'largest');
        $this->assertSame([null, null, '7.3500'], Measurement::normalize(PricingUnit::SQM, null, null, '7.35'), 'area given directly');
    }

    public function test_pieces_and_fixed(): void
    {
        $this->assertSame([null, null, '3'], Measurement::normalize(PricingUnit::PIECE, null, null, '3'));
        $this->assertSame([null, null, '1'], Measurement::normalize(PricingUnit::PIECE, null, null, null));
        $this->assertSame([null, null, '1'], Measurement::normalize(PricingUnit::FIXED, null, null, null));
        $this->assertSame([null, null, '1'], Measurement::normalize(PricingUnit::FIXED, null, null, '1'));
    }

    /** @return array<string, array{PricingUnit, ?string, ?string, ?string}> */
    public static function invalid(): array
    {
        return [
            'zero length' => [PricingUnit::SQM, '0', '2.10', null],
            'zero width' => [PricingUnit::SQM, '3.00', '0.00', null],
            'negative' => [PricingUnit::SQM, '-3', '2', null],
            'three decimals' => [PricingUnit::SQM, '3.505', '2', null],
            'too long' => [PricingUnit::SQM, '100.01', '2', null],
            'only length' => [PricingUnit::SQM, '3', null, null],
            'nothing' => [PricingUnit::SQM, null, null, null],
            'zero area' => [PricingUnit::SQM, null, null, '0'],
            'area too precise' => [PricingUnit::SQM, null, null, '1.00001'],
            'area too large' => [PricingUnit::SQM, null, null, '10000.0001'],
            'garbage' => [PricingUnit::SQM, 'abc', '2', null],
            'exponent' => [PricingUnit::SQM, '1e2', '2', null],
            'fractional pieces' => [PricingUnit::PIECE, null, null, '1.5'],
            'zero pieces' => [PricingUnit::PIECE, null, null, '0'],
            'too many pieces' => [PricingUnit::PIECE, null, null, '10001'],
            'negative pieces' => [PricingUnit::PIECE, null, null, '-1'],
            'fixed with sides' => [PricingUnit::FIXED, '1', '1', null],
            'fixed times two' => [PricingUnit::FIXED, null, null, '2'],
        ];
    }

    #[DataProvider('invalid')]
    public function test_invalid_measurements_are_rule_violations_not_crashes(PricingUnit $unit, ?string $length, ?string $width, ?string $quantity): void
    {
        $this->expectException(DomainRuleViolation::class);
        Measurement::normalize($unit, $length, $width, $quantity);
    }
}
