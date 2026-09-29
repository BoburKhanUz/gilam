<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\DeviceToken;
use App\Models\UserNotification;
use Illuminate\Console\Command;

/**
 * Daily retention (PHASE_13 D9): notifications older than 12 months and
 * device tokens the app has not refreshed for 60 days are deleted.
 */
class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune';

    protected $description = 'Delete notifications past retention and idle device tokens';

    public function handle(): int
    {
        $notifications = UserNotification::query()
            ->where('created_at', '<', now()->subMonths((int) config('push.retention.notification_months')))
            ->delete();
        $devices = DeviceToken::query()
            ->where('last_used_at', '<', now()->subDays((int) config('push.retention.device_token_idle_days')))
            ->delete();

        $this->info("Notifications deleted: {$notifications}, idle devices removed: {$devices}");

        return self::SUCCESS;
    }
}
