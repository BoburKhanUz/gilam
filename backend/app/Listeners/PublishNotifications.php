<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Notifications\OrderNotifications;
use App\Domain\Notifications\SubscriptionNotifications;
use App\Events\Notifications\OrderHistoryRecorded;
use App\Events\Notifications\OrderPaymentRecorded;
use App\Events\Notifications\SubscriptionPaymentRecorded;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\SubscriptionPayment;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Business events → stored notifications, on the queue (PHASE_13 §18). The
 * events are dispatched after commit; publishing is idempotent, so a retry
 * never duplicates anything.
 */
final class PublishNotifications implements ShouldQueue
{
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public bool $afterCommit = true;

    public function __construct(
        private readonly OrderNotifications $orders,
        private readonly SubscriptionNotifications $subscriptions,
    ) {}

    public function handleOrderHistoryRecorded(OrderHistoryRecorded $event): void
    {
        $row = OrderStatusHistory::withoutGlobalScopes()->find($event->historyId);
        if ($row !== null) {
            $this->orders->forHistory($row);
        }
    }

    public function handleOrderPaymentRecorded(OrderPaymentRecorded $event): void
    {
        $payment = Payment::withoutGlobalScopes()->find($event->paymentId);
        if ($payment !== null) {
            $this->orders->forPayment($payment);
        }
    }

    public function handleSubscriptionPaymentRecorded(SubscriptionPaymentRecorded $event): void
    {
        $payment = SubscriptionPayment::withoutGlobalScopes()->find($event->subscriptionPaymentId);
        if ($payment !== null) {
            $this->subscriptions->forPayment($payment);
        }
    }
}
