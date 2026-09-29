<?php

declare(strict_types=1);

namespace App\Domain\Payments\Gateway;

enum PaymentPurpose: string
{
    /** A customer paying an order (payments ledger). */
    case ORDER = 'order';
    /** A factory paying its subscription (subscription_payments ledger). */
    case SUBSCRIPTION = 'subscription';
}
