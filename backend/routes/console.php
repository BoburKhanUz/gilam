<?php

use App\Console\Commands\InfrastructureCheck;
use App\Console\Commands\OperationsHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Lets `infra:check` (and later, monitoring) detect a dead scheduler.
Schedule::call(fn () => Cache::put(InfrastructureCheck::SCHEDULER_HEARTBEAT_KEY, now()->getTimestamp(), now()->addMinutes(10)))
    ->everyMinute()
    ->name('infrastructure-heartbeat')
    ->withoutOverlapping();

// Expired API tokens are already rejected; this just removes the rows.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Persists subscription states the clock already implies (access never waits for it).
Schedule::command('subscriptions:sync')->hourly()->withoutOverlapping();

// Phase 13: owner reminders (7 days, 1 day, expired) after the sync persisted states.
Schedule::command('subscriptions:remind')->hourly()->withoutOverlapping();

// Phase 15 (QF2): stored idempotent results are kept 24 hours.
Schedule::command('idempotency:prune')->hourly()->withoutOverlapping();

// Phase 13 retention: 12 months of notifications, 60 idle days for device tokens.
Schedule::command('notifications:prune')->daily()->withoutOverlapping();

// Phase 16: production heartbeat + alerts (OPS_HEARTBEAT_ENABLED). In the
// background, so the queue round trip never delays the tasks above, and
// without an overlap lock, so it still runs (and alerts) while Redis is down.
Schedule::command(OperationsHeartbeat::class)
    ->everyFiveMinutes()
    ->runInBackground()
    ->when(fn (): bool => (bool) config('ops.heartbeat.enabled'));
