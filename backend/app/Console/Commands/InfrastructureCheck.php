<?php

namespace App\Console\Commands;

use App\Support\Infrastructure\InfrastructureProbe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class InfrastructureCheck extends Command
{
    public const SCHEDULER_HEARTBEAT_KEY = 'infra:scheduler-heartbeat';

    protected $signature = 'infra:check {--queue-timeout=20 : Seconds to wait for the queue worker to process the probe job}';

    protected $description = 'Verify every infrastructure dependency end to end: database, Redis, queue worker, scheduler, object storage';

    public function handle(InfrastructureProbe $probe): int
    {
        $checks = [
            'Database' => function () use ($probe) {
                $probe->checkDatabase();

                return 'connection "'.config('database.default').'"';
            },
            'Redis' => function () use ($probe) {
                $probe->checkRedis();

                return 'PING ok';
            },
            'Queue worker' => fn () => $this->checkQueue($probe),
            'Scheduler' => fn () => $this->checkScheduler(),
            'Object storage' => fn () => $this->checkStorage($probe),
        ];

        $failures = 0;

        foreach ($checks as $name => $check) {
            try {
                $this->components->twoColumnDetail($name, '<fg=green;options=bold>OK</> '.$check());
            } catch (Throwable $e) {
                $failures++;
                $this->components->twoColumnDetail($name, '<fg=red;options=bold>FAIL</> '.$e->getMessage());
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function checkQueue(InfrastructureProbe $probe): string
    {
        $connection = $probe->checkQueue((int) $this->option('queue-timeout'));

        return 'probe job processed via "'.$connection.'" connection';
    }

    private function checkScheduler(): string
    {
        $last = Cache::get(self::SCHEDULER_HEARTBEAT_KEY);

        if ($last === null) {
            throw new RuntimeException('no heartbeat recorded — is the scheduler running? (it ticks once per minute)');
        }

        $age = now()->getTimestamp() - (int) $last;

        if ($age > 120) {
            throw new RuntimeException("last heartbeat was {$age}s ago — the scheduler appears stalled");
        }

        return "last heartbeat {$age}s ago";
    }

    private function checkStorage(InfrastructureProbe $probe): string
    {
        $status = $probe->checkStorage();

        return 'write/read/delete ok on "'.config('filesystems.default').'" disk'
            .($status !== null ? ", anonymous read refused (HTTP {$status})" : '');
    }
}
