<?php

namespace Tests\Feature\Pricing;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Payments\RecordPayment;
use App\Domain\Pricing\OrderCalculation;
use App\Enums\PaymentMethod;
use App\Models\Order;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsDomain;
use Tests\Concerns\BuildsPricingScenarios;
use Tests\TestCase;

class OverpaymentTest extends TestCase
{
    use BuildsDomain, BuildsPricingScenarios, RefreshDatabase;

    /** Prepay on the estimate, then finalize at the measured size. */
    private function prepaidThenMeasured(int $prepaid, string $length, string $width): Order
    {
        ['order' => $order, 'carpet' => $carpet] = $this->estimatedOrder(); // estimate 123,200
        (new RecordPayment)->handle($order, $prepaid, PaymentMethod::CASH, $order->factory->owner);
        $this->measure($carpet, $length, $width);
        (new FinalizeOrderPricing)->handle($order->fresh(), $order->factory->owner);

        return $order->fresh();
    }

    public function test_final_below_the_prepayment_becomes_credit_not_a_negative_balance(): void
    {
        // 2.00 × 2.00 = 4 m² × 12,000 = 48,000 + 20,000 + 15,000 = 83,000; prepaid 100,000.
        $order = $this->prepaidThenMeasured(100_000, '2.00', '2.00');

        $this->assertSame(83_000, $order->final_total);
        $this->assertSame(0, $order->remaining_amount);
        $this->assertSame(17_000, $order->credit_amount);

        $payment = $this->app->make(OrderCalculation::class)->describe($order)['payment'];
        $this->assertSame(['payable_total' => 83_000, 'payable_basis' => 'final', 'paid_amount' => 100_000,
            'remaining_amount' => 0, 'credit_amount' => 17_000, 'state' => 'overpaid'], $payment);

        // No further payment can be taken on an overpaid order.
        $this->expectException(DomainRuleViolation::class);
        (new RecordPayment)->handle($order, 1, PaymentMethod::CASH);
    }

    public function test_final_equal_to_the_prepayment(): void
    {
        $order = $this->prepaidThenMeasured(123_200, '3.50', '2.10');

        $this->assertSame([123_200, 0, 0], [$order->final_total, $order->remaining_amount, $order->credit_amount]);
        $this->assertSame('paid', $this->app->make(OrderCalculation::class)->describe($order)['payment']['state']);
    }

    public function test_final_above_the_prepayment_leaves_the_difference_to_pay(): void
    {
        $order = $this->prepaidThenMeasured(100_000, '3.60', '2.20'); // 130,040

        $this->assertSame([30_040, 0], [$order->remaining_amount, $order->credit_amount]);
        $this->assertSame('partially_paid', $this->app->make(OrderCalculation::class)->describe($order)['payment']['state']);

        (new RecordPayment)->handle($order, 30_040, PaymentMethod::CARD);
        $this->assertSame([0, 0], [$order->fresh()->remaining_amount, $order->fresh()->credit_amount]);
    }

    public function test_the_columns_are_generated_by_postgresql(): void
    {
        $order = $this->prepaidThenMeasured(100_000, '2.00', '2.00');
        $row = DB::selectOne('SELECT remaining_amount, credit_amount, paid_amount - final_total AS diff FROM orders WHERE id = ?', [$order->id]);

        $this->assertSame([0, 17_000, 17_000], [(int) $row->remaining_amount, (int) $row->credit_amount, (int) $row->diff]);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => DB::update('UPDATE orders SET credit_amount = 0 WHERE id = ?', [$order->id]));
    }
}
