<?php

namespace Tests\Feature\Domain;

use App\Domain\DomainRuleViolation;
use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Concerns\BuildsDomain;
use Tests\TestCase;

class PaymentsTest extends TestCase
{
    use BuildsDomain, RefreshDatabase;

    /** An order finally priced at 189,980 UZS. */
    private function pricedOrder(): Order
    {
        ['factory' => $factory, 'wash' => $wash, 'disinfection' => $disinfection, 'delivery' => $delivery] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory, delivery: true);
        $carpet = (new AddOrderItem)->handle($order, $wash, length: '3', width: '4');
        (new AddOrderItem)->handle($order, $disinfection, parent: $carpet);
        (new AddOrderItem)->handle($order, $delivery);
        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order, $status);
        }
        (new RecordMeasurement)->handle($carpet, $factory->owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order, $factory->owner);

        return $order->fresh();
    }

    public function test_multiple_payments_reduce_the_remaining_amount(): void
    {
        $order = $this->pricedOrder();
        $this->assertSame(189_980, $order->remaining_amount);

        (new RecordPayment)->handle($order, 100_000, PaymentMethod::CASH, $order->factory->owner);
        $this->assertSame(100_000, $order->paid_amount);
        $this->assertSame(89_980, $order->remaining_amount);

        (new RecordPayment)->handle($order, 89_980, PaymentMethod::CARD, $order->factory->owner, reference: 'POS-7781');
        $this->assertSame(189_980, $order->paid_amount);
        $this->assertSame(0, $order->remaining_amount);

        $this->assertCount(2, $order->payments);
        $this->assertSame([100_000, 89_980], $order->payments->pluck('amount')->all());
        $this->assertTrue($order->payments->every(fn ($p) => $p->status === PaymentStatus::COMPLETED && $p->paid_at !== null));
        $this->assertSame($order->factory_id, $order->payments->first()->factory_id);
    }

    public function test_overpayment_is_rejected(): void
    {
        $order = $this->pricedOrder();
        (new RecordPayment)->handle($order, 100_000, PaymentMethod::CASH);

        try {
            (new RecordPayment)->handle($order, 89_981, PaymentMethod::CASH);
            $this->fail('Overpayment accepted.');
        } catch (DomainRuleViolation) {
        }

        $this->assertSame(100_000, $order->fresh()->paid_amount);
        $this->assertCount(1, $order->payments()->get());
    }

    public function test_prepayment_against_the_estimate_before_final_pricing(): void
    {
        ['factory' => $factory, 'wash' => $wash] = $this->factoryWithCatalog();
        $order = $this->newOrder($factory);
        (new AddOrderItem)->handle($order, $wash, length: '3', width: '4'); // estimate 144,000

        (new RecordPayment)->handle($order, 50_000, PaymentMethod::CASH);

        $this->assertSame(94_000, $order->fresh()->remaining_amount);
    }

    public function test_non_positive_amounts_and_cancelled_orders_are_rejected(): void
    {
        $order = $this->pricedOrder();

        foreach ([0, -5] as $amount) {
            try {
                (new RecordPayment)->handle($order, $amount, PaymentMethod::CASH);
                $this->fail("Accepted amount {$amount}.");
            } catch (DomainRuleViolation) {
            }
        }

        ['factory' => $factory] = $this->factoryWithCatalog();
        $cancelled = $this->newOrder($factory);
        (new ChangeOrderStatus)->handle($cancelled, OrderStatus::CANCELLED, note: 'Customer changed their mind');

        $this->expectException(DomainRuleViolation::class);
        (new RecordPayment)->handle($cancelled, 1_000, PaymentMethod::CASH);
    }

    public function test_payments_are_never_deleted(): void
    {
        $order = $this->pricedOrder();
        $payment = (new RecordPayment)->handle($order, 100_000, PaymentMethod::CASH);

        $this->expectException(LogicException::class);
        $payment->delete();
    }
}
