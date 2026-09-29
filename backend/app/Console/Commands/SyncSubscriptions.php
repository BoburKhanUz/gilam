<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Subscriptions\SubscriptionLifecycle;
use Illuminate\Console\Command;

/**
 * Hourly: persists the states the clock already implies (past_due /
 * expired / cancelled) and audits each change. Access never depends on it —
 * entitlements are computed from the dates on every request
 * (SUBSCRIPTION_SAAS.md §7).
 */
class SyncSubscriptions extends Command
{
    protected $signature = 'subscriptions:sync';

    protected $description = 'Persist subscription states that reached the end of their term or grace period';

    public function handle(SubscriptionLifecycle $lifecycle): int
    {
        $changed = $lifecycle->sync();
        $this->info("Subscriptions updated: {$changed}");

        return self::SUCCESS;
    }
}
