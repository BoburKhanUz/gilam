<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\SubscriptionNotifications;
use Illuminate\Console\Command;

/**
 * Hourly: tells factory owners that their term ends in 7 days / 1 day, and
 * that it expired (PHASE_13 D6). Idempotent — each reminder is sent once per
 * term end and threshold, however often it runs.
 */
class RemindSubscriptions extends Command
{
    protected $signature = 'subscriptions:remind';

    protected $description = 'Notify factory owners of subscriptions ending in 7 days or 1 day, and of expired ones';

    public function handle(SubscriptionNotifications $notifications): int
    {
        $sent = $notifications->remind();
        $this->info("Expiring reminders: {$sent['expiring']}, expired notices: {$sent['expired']}");

        return self::SUCCESS;
    }
}
