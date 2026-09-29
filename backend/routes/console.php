<?php

use App\Console\Commands\InfrastructureCheck;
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
