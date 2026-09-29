<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

/**
 * The only driver (D3): payments are recorded by staff / the Super Admin
 * after the money arrived; nothing is collected online.
 */
final class ManualPaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'manual';
    }

    public function supportsOnlinePayments(): bool
    {
        return false;
    }

    public function initiate(PaymentIntent $intent): PaymentInitiation
    {
        throw new UnsupportedPaymentOperation('Online payments are not available: payments are recorded manually after they are received.');
    }
}
