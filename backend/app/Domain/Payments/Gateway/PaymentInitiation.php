<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

/** A provider's answer to initiate(): where the payer goes, and the provider's id. */
final readonly class PaymentInitiation
{
    public function __construct(
        public string $providerReference,
        public ?string $redirectUrl,
    ) {}
}
