<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Events\Notifications\OrderPaymentRecorded;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records a completed customer payment (manual/internal — decision D3) and
 * updates the order's paid amount in the same transaction, with the order row
 * locked so concurrent payments can't overpay. remaining_amount follows
 * automatically (generated column).
 */
final class RecordPayment
{
    public function handle(
        Order $order,
        int $amount,
        PaymentMethod $method,
        ?User $by = null,
        ?string $reference = null,
        ?string $notes = null,
    ): Payment {
        if ($amount <= 0) {
            throw new DomainRuleViolation('A payment amount must be greater than zero.');
        }

        return DB::transaction(function () use ($order, $amount, $method, $by, $reference, $notes) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($locked->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true)) {
                throw new DomainRuleViolation('Payments cannot be recorded for a cancelled or rejected order.');
            }

            if ($amount > $locked->remaining_amount) {
                throw new DomainRuleViolation("The payment exceeds the remaining amount ({$locked->remaining_amount} UZS).");
            }

            $payment = new Payment;
            $payment->forceFill([
                'factory_id' => $locked->factory_id,
                'order_id' => $locked->id,
                'type' => PaymentType::PAYMENT,
                'method' => $method,
                'status' => PaymentStatus::COMPLETED,
                'amount' => $amount,
                'reference' => $reference,
                'paid_at' => now(),
                'notes' => $notes,
                'created_by' => $by?->id,
            ])->save();

            $locked->forceFill(['paid_amount' => $locked->paid_amount + $amount])->save();

            app(AuditLogger::class)->record($by, AuditAction::PAYMENT_RECORDED, $payment, [
                'order_id' => $locked->id, 'amount' => $amount, 'method' => $method->value,
                'paid_amount' => $locked->paid_amount, 'remaining_amount' => max($locked->payableTotal() - $locked->paid_amount, 0),
            ], factoryId: $locked->factory_id);
            $order->refresh();

            OrderPaymentRecorded::dispatch($payment->id);

            return $payment;
        });
    }
}
