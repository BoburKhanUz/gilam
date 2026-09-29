<?php

declare(strict_types=1);

namespace App\Events\Notifications;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer payment was recorded on an order. Dispatched only after the surrounding database transaction commits
 * (PHASE_13 C9): a rolled-back change notifies nobody.
 */
final class OrderPaymentRecorded implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly int $paymentId) {}
}
