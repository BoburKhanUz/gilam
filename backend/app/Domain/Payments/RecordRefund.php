<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\DomainRuleViolation;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Pays money back to the customer (Phase 10): a completed `refund` row that
 * settles the order's credit — money paid beyond what the order is worth
 * (cancelled / rejected orders are worth 0). Never more than the current
 * credit: the order row is locked and the generated credit_amount re-read
 * inside the transaction, so concurrent refunds cannot exceed it. Payment
 * rows are never changed or deleted.
 */
final class RecordRefund
{
    public const NO_CREDIT = 'no_credit';

    public const EXCEEDS_CREDIT = 'refund_exceeds_credit';

    public function handle(
        Order $order,
        int $amount,
        PaymentMethod $method,
        ?User $by = null,
        ?string $reference = null,
        ?string $notes = null,
    ): Payment {
        if ($amount <= 0) {
            throw new DomainRuleViolation('A refund amount must be greater than zero.');
        }

        return DB::transaction(function () use ($order, $amount, $method, $by, $reference, $notes) {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $creditBefore = (int) $locked->credit_amount;

            if ($creditBefore <= 0) {
                throw new DomainRuleViolation('This order has no credit to refund.', self::NO_CREDIT);
            }

            if ($amount > $creditBefore) {
                throw new DomainRuleViolation("The refund exceeds the order's credit ({$creditBefore}).", self::EXCEEDS_CREDIT);
            }

            $payment = new Payment;
            $payment->forceFill([
                'factory_id' => $locked->factory_id,
                'order_id' => $locked->id,
                'type' => PaymentType::REFUND,
                'method' => $method,
                'status' => PaymentStatus::COMPLETED,
                'amount' => $amount,
                'reference' => $reference,
                'paid_at' => now(),
                'notes' => $notes,
                'created_by' => $by?->id,
            ])->save();

            $locked->forceFill(['paid_amount' => $locked->paid_amount - $amount])->save();
            $creditAfter = (int) DB::table('orders')->where('id', $locked->id)->value('credit_amount');

            app(AuditLogger::class)->record($by, AuditAction::PAYMENT_REFUNDED, $payment, [
                'order_id' => $locked->id, 'amount' => $amount, 'method' => $method->value,
                'credit_before' => $creditBefore, 'credit_after' => $creditAfter,
            ], factoryId: $locked->factory_id);
            $order->refresh();

            return $payment;
        });
    }
}
