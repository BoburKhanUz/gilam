<?php

namespace Tests\Unit\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\OrderCalculator;
use App\Domain\Pricing\PricingEngine;
use App\Domain\Pricing\PricingLine;
use App\Enums\DiscountType;
use App\Enums\OrderPaymentState;
use App\Enums\PricingUnit;
use App\Enums\ServiceKind;
use App\Models\Service;
use App\Models\ServicePrice;
use PHPUnit\Framework\TestCase;

/** The canonical engine on in-memory services: no database, integers only. */
class PricingEngineTest extends TestCase
{
    private int $ids = 0;

    private function line(ServiceKind $kind, PricingUnit $unit, int $price, ?string $length = null, ?string $width = null, ?string $quantity = null, string $name = 'Service'): PricingLine
    {
        $service = (new Service)->forceFill(['id' => ++$this->ids, 'name' => $name, 'kind' => $kind, 'pricing_unit' => $unit]);
        $row = (new ServicePrice)->forceFill(['id' => $this->ids, 'amount' => $price]);

        return PricingLine::forService($service, $row, $length, $width, $quantity);
    }

    private function wash(string $l, string $w, int $price = 12_000): PricingLine
    {
        return $this->line(ServiceKind::MAIN, PricingUnit::SQM, $price, $l, $w, name: 'Gilam yuvish');
    }

    private function disinfection(): PricingLine
    {
        return $this->line(ServiceKind::ADDITIONAL, PricingUnit::FIXED, 20_000, name: 'Dezinfeksiya');
    }

    private function delivery(): PricingLine
    {
        return $this->line(ServiceKind::DELIVERY, PricingUnit::FIXED, 15_000, name: 'Yetkazib berish');
    }

    public function test_the_estimate_example(): void
    {
        $result = (new PricingEngine)->calculate([$this->wash('3.50', '2.10'), $this->disinfection(), $this->delivery()], null, null, 0);

        $this->assertSame([88_200, 20_000, 15_000], array_column($result->lines, 'amount'));
        $this->assertSame(123_200, $result->totals->total);
        $breakdown = $result->toArray();
        $this->assertSame('7.3500', $breakdown['lines'][0]['quantity']);
        $this->assertSame(12_000, $breakdown['lines'][0]['unit_price']);
        $this->assertSame([88_200, 20_000, 15_000, 0, 0, 123_200], [$breakdown['subtotal'], $breakdown['additional_total'], $breakdown['delivery_total'],
            $breakdown['discount'], $breakdown['minimum_order_adjustment'], $breakdown['total']]);
    }

    public function test_the_final_example_and_the_worked_example(): void
    {
        $engine = new PricingEngine;

        $this->assertSame(130_040, $engine->calculate([$this->wash('3.60', '2.20'), $this->disinfection(), $this->delivery()], null, null, 0)->totals->total);
        $this->assertSame(154_980, $engine->calculate([$this->wash('3.15', '4.10')], null, null, 0)->totals->total);
        $this->assertSame(189_980, $engine->calculate([$this->wash('3.15', '4.10'), $this->disinfection(), $this->delivery()], null, null, 0)->totals->total);
        $this->assertSame(144_000, $engine->calculate([$this->wash('3', '4')], null, null, 0)->totals->total);
    }

    public function test_half_up_rounding(): void
    {
        $engine = new PricingEngine;
        $area = fn (string $a, int $price) => $engine->calculate([$this->line(ServiceKind::MAIN, PricingUnit::SQM, $price, quantity: $a)], null, null, 0)->totals->total;

        $this->assertSame(3, $area('0.0002', 12_500));   // 2.5 → 3
        $this->assertSame(2, $area('0.0002', 12_499));   // 2.4998 → 2
        $this->assertSame(1, $area('0.0001', 5_000));    // 0.5 → 1
        $this->assertSame(0, $area('0.0001', 4_999));    // 0.4999 → 0
        $this->assertSame(120_000_000, $area('10000', 12_000));
    }

    public function test_mixed_units_and_many_lines(): void
    {
        $lines = [
            $this->wash('2.00', '3.00'),                                                  // 72,000
            $this->wash('1.50', '2.50', 15_000),                                          // 3.75 × 15,000 = 56,250
            $this->line(ServiceKind::MAIN, PricingUnit::PIECE, 35_000, quantity: '2'),    // 70,000
            $this->line(ServiceKind::ADDITIONAL, PricingUnit::PIECE, 5_000, quantity: '3'), // 15,000
            $this->disinfection(),                                                        // 20,000
            $this->delivery(),                                                            // 15,000
        ];

        $totals = (new PricingEngine)->calculate($lines, null, null, 0)->totals;

        $this->assertSame([198_250, 35_000, 15_000, 248_250], [$totals->subtotal, $totals->additionalTotal, $totals->deliveryTotal, $totals->total]);
    }

    public function test_discounts_never_touch_delivery(): void
    {
        $lines = [$this->wash('10', '10', 1_000), $this->disinfection(), $this->delivery()]; // 100,000 + 20,000 + 15,000
        $engine = new PricingEngine;

        $percent = $engine->calculate($lines, DiscountType::PERCENT, 1_000, 0)->totals;
        $this->assertSame(12_000, $percent->discount);
        $this->assertSame(123_000, $percent->total);

        $fixed = $engine->calculate($lines, DiscountType::FIXED, 120_000, 0)->totals;
        $this->assertSame(15_000, $fixed->total, 'the whole eligible base, delivery stays');

        $full = $engine->calculate($lines, DiscountType::PERCENT, 10_000, 0)->totals; // 100 %
        $this->assertSame([120_000, 15_000], [$full->discount, $full->total]);
    }

    public function test_discount_limits(): void
    {
        PricingEngine::assertDiscountFits(DiscountType::FIXED, 120_000, 120_000);
        PricingEngine::assertDiscountFits(DiscountType::PERCENT, 10_000, 0);
        PricingEngine::assertDiscountFits(null, null, 0);

        foreach ([[DiscountType::FIXED, 120_001], [DiscountType::FIXED, -1], [DiscountType::PERCENT, 10_001], [DiscountType::FIXED, null], [null, 5]] as [$type, $value]) {
            try {
                PricingEngine::assertDiscountFits($type, $value, 120_000);
                $this->fail('Accepted '.($type?->value ?? 'null').' '.var_export($value, true));
            } catch (DomainRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_shrunken_base_caps_a_fixed_discount_and_says_so(): void
    {
        $result = (new PricingEngine)->calculate([$this->wash('1', '1', 30_000), $this->delivery()], DiscountType::FIXED, 50_000, 0);

        $this->assertSame(30_000, $result->totals->discount);
        $this->assertSame(15_000, $result->totals->total);
        $this->assertTrue($result->discountCapped);
        $this->assertTrue($result->toArray()['discount_capped']);
    }

    public function test_minimum_order_tops_up_the_service_charge_only(): void
    {
        $engine = new PricingEngine;

        $below = $engine->calculate([$this->wash('5', '1.25'), $this->delivery()], null, null, 100_000)->totals; // 75,000 cleaning
        $this->assertSame(25_000, $below->minimumAdjustment);
        $this->assertSame(115_000, $below->total, 'delivery is added after the top-up');

        $exact = $engine->calculate([$this->wash('5', '1.25'), $this->disinfection()], null, null, 95_000)->totals;
        $this->assertSame([0, 95_000], [$exact->minimumAdjustment, $exact->total]);

        $above = $engine->calculate([$this->wash('10', '10', 1_500)], null, null, 100_000)->totals;
        $this->assertSame([0, 150_000], [$above->minimumAdjustment, $above->total]);

        $discounted = $engine->calculate([$this->wash('10', '10', 1_100)], DiscountType::FIXED, 20_000, 100_000)->totals; // 110,000 − 20,000 = 90,000
        $this->assertSame([20_000, 10_000, 100_000], [$discounted->discount, $discounted->minimumAdjustment, $discounted->total]);

        $deliveryOnly = $engine->calculate([$this->delivery()], null, null, 100_000)->totals;
        $this->assertSame([0, 15_000], [$deliveryOnly->minimumAdjustment, $deliveryOnly->total]);
        $this->assertSame(0, $engine->calculate([], null, null, 100_000)->totals->total);
    }

    public function test_minimum_adjustment_formula(): void
    {
        $this->assertSame(25_000, OrderCalculator::minimumAdjustment(100_000, 75_000, true));
        $this->assertSame(0, OrderCalculator::minimumAdjustment(100_000, 100_000, true));
        $this->assertSame(0, OrderCalculator::minimumAdjustment(100_000, 150_000, true));
        $this->assertSame(0, OrderCalculator::minimumAdjustment(100_000, 0, false));
        $this->assertSame(0, OrderCalculator::minimumAdjustment(0, 5_000, true));
    }

    public function test_same_input_same_result(): void
    {
        $lines = [$this->wash('3.50', '2.10'), $this->disinfection(), $this->delivery()];
        $engine = new PricingEngine;

        $this->assertSame($engine->calculate($lines, DiscountType::PERCENT, 750, 50_000)->toArray(), $engine->calculate($lines, DiscountType::PERCENT, 750, 50_000)->toArray());
    }

    public function test_payment_state(): void
    {
        $this->assertSame(OrderPaymentState::UNPAID, OrderPaymentState::of(189_980, 0));
        $this->assertSame(OrderPaymentState::PARTIALLY_PAID, OrderPaymentState::of(189_980, 100_000));
        $this->assertSame(OrderPaymentState::PAID, OrderPaymentState::of(189_980, 189_980));
        $this->assertSame(OrderPaymentState::OVERPAID, OrderPaymentState::of(80_000, 100_000));
    }
}
