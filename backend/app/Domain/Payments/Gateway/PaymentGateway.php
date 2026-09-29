<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

/**
 * The payment-provider boundary of decision D3 (MASTER_ARCHITECTURE §8) and
 * PHASE_13 D10: the order and subscription payment domain talks to a
 * provider only through this contract, selected by PAYMENT_DRIVER. The only
 * driver is `manual` — money is recorded after it arrived (RecordPayment,
 * SubscriptionLifecycle); no online payment, callback or webhook exists
 * until a provider and its rules are approved.
 */
interface PaymentGateway
{
    /** The driver name (PAYMENT_DRIVER). */
    public function name(): string;

    /** Whether payments can be collected online through this driver. */
    public function supportsOnlinePayments(): bool;

    /**
     * Starts collecting a payment online.
     *
     * @throws UnsupportedPaymentOperation when the driver cannot (manual)
     */
    public function initiate(PaymentIntent $intent): PaymentInitiation;
}
