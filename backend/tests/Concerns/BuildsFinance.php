<?php

namespace Tests\Concerns;

use App\Domain\Orders\AddOrderItem;
use App\Domain\Orders\ChangeOrderStatus;
use App\Domain\Orders\FinalizeOrderPricing;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Orders\RecordMeasurement;
use App\Domain\Payments\RecordPayment;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Factory;
use App\Models\FactoryCustomer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Service;
use Carbon\CarbonImmutable;

/** Phase 10 money fixtures, through the real domain actions. Requires BuildsDomain. */
trait BuildsFinance
{
    /**
     * Estimated 4 × 4 m (192,000), paid in full up front, measured 3.15 × 4.10
     * (154,980 final): 37,020 credit. Measuring, or completed.
     *
     * @param  array{factory: Factory, wash: Service}  $catalog
     */
    protected function overpaidOrder(array $catalog, bool $complete = false, ?FactoryCustomer $customer = null): Order
    {
        $factory = $catalog['factory'];
        $order = $this->newOrder($factory, $customer);
        $carpet = (new AddOrderItem)->handle($order, $catalog['wash'], length: '4', width: '4');
        (new RecordPayment)->handle($order->fresh(), 192_000, PaymentMethod::CARD, $factory->owner);

        foreach ([OrderStatus::ACCEPTED, OrderStatus::RECEIVED, OrderStatus::MEASURING] as $status) {
            (new ChangeOrderStatus)->handle($order->fresh(), $status);
        }

        (new RecordMeasurement)->handle($carpet, $factory->owner, length: '3.15', width: '4.10');
        (new FinalizeOrderPricing)->handle($order->fresh(), $factory->owner);

        if ($complete) {
            app(OrderWorkflow::class)->confirmFinalPrice($order->fresh(), $factory->owner);
            foreach ([OrderStatus::WASHING, OrderStatus::DRYING, OrderStatus::READY, OrderStatus::COMPLETED] as $status) {
                (new ChangeOrderStatus)->handle($order->fresh(), $status);
            }
        }

        return $order->fresh();
    }

    /** A 192,000 estimate, $paid paid, then cancelled (or rejected): all of $paid is credit. */
    protected function closedPaidOrder(array $catalog, int $paid, OrderStatus $close = OrderStatus::CANCELLED): Order
    {
        $order = $this->newOrder($catalog['factory']);
        (new AddOrderItem)->handle($order, $catalog['wash'], length: '4', width: '4');
        (new RecordPayment)->handle($order->fresh(), $paid, PaymentMethod::CASH, $catalog['factory']->owner);
        (new ChangeOrderStatus)->handle($order->fresh(), $close, note: 'Test reason');

        return $order->fresh();
    }

    /**
     * A raw ledger row at an exact UTC instant (boundary / status tests).
     * Completed rows move paid_amount like the real actions do.
     */
    protected function ledgerRow(Order $order, int $amount, string $paidAtUtc, PaymentType $type = PaymentType::PAYMENT,
        PaymentStatus $status = PaymentStatus::COMPLETED, PaymentMethod $method = PaymentMethod::CASH): Payment
    {
        $payment = new Payment;
        $payment->forceFill([
            'factory_id' => $order->factory_id, 'order_id' => $order->id, 'type' => $type, 'method' => $method,
            'status' => $status, 'amount' => $amount,
            // Non-completed rows carry a paid_at too: only the status may exclude them.
            'paid_at' => CarbonImmutable::parse($paidAtUtc, 'UTC'),
        ])->save();

        if ($status === PaymentStatus::COMPLETED) {
            $order->forceFill(['paid_amount' => $order->fresh()->paid_amount + ($type === PaymentType::REFUND ? -$amount : $amount)])->save();
        }

        return $payment;
    }
}
