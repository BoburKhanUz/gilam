<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Infrastructure\InfrastructureProbe;
use App\Support\Operations\OperationsAlerts;
use Illuminate\Console\Command;
use Throwable;

/**
 * Production heartbeat (Phase 16, docs/operations/MONITORING.md): probes the
 * database, Redis, a real queue round trip and object storage. All passing →
 * the external heartbeat URL is requested (dead-man's switch). Any failing →
 * a Telegram alert (once per cooldown) and no ping, so the external monitor
 * fires as well. The scheduler runs it, so a dead scheduler stops the pings.
 */
class OperationsHeartbeat extends Command
{
    public const ALERT_KEY = 'heartbeat';

    protected $signature = 'ops:heartbeat';

    protected $description = 'Probe the database, Redis, the queue worker and object storage; ping the heartbeat URL on success, alert on failure';

    public function handle(InfrastructureProbe $probe, OperationsAlerts $alerts): int
    {
        $checks = [
            'database' => fn () => $probe->checkDatabase(),
            'redis' => fn () => $probe->checkRedis(),
            'queue' => fn () => $probe->checkQueue((int) config('ops.heartbeat.queue_timeout_seconds')),
            'storage' => fn () => $probe->checkStorage(),
        ];

        $failures = [];

        foreach ($checks as $name => $check) {
            try {
                $check();
            } catch (Throwable $e) {
                $failures[$name] = OperationsAlerts::reason($e);
            }
        }

        if ($failures !== []) {
            $lines = array_map(fn (string $name, string $reason) => "- {$name}: {$reason}", array_keys($failures), $failures);
            $alerts->failing(self::ALERT_KEY, "health checks failing\n".implode("\n", $lines));

            foreach ($lines as $line) {
                $this->error($line);
            }

            return self::FAILURE;
        }

        $pinged = $alerts->pingHeartbeat();
        $alerts->recovered(self::ALERT_KEY, 'health checks passing again');

        $window = (int) config('ops.heartbeat.failed_jobs_window_minutes');
        $failedJobs = rescue(fn () => $probe->recentFailedJobs($window), 0, report: false);

        if ($failedJobs > 0) {
            $alerts->warning('failed-jobs', "{$failedJobs} queued job(s) failed in the last {$window} minutes (see failed_jobs)");
            $this->warn("{$failedJobs} queued job(s) failed in the last {$window} minutes");
        }

        $this->info('database, redis, queue, storage ok'.($pinged ? '; heartbeat sent' : ''));

        return self::SUCCESS;
    }
}
