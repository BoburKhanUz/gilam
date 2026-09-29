<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

use InvalidArgumentException;

/** What is to be paid: whole soʻm (D2), what for, and our own reference. */
final readonly class PaymentIntent
{
    public function __construct(
        public int $amount,
        public PaymentPurpose $purpose,
        public int $referenceId,
    ) {
        if ($amount <= 0) {
            throw new InvalidArgumentException('A payment amount must be greater than zero.');
        }
    }
}
