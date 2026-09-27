<?php

namespace App\Console\Commands;

use App\Jobs\Infrastructure\RecordQueueHeartbeat;
use App\Support\Infrastructure\InfrastructureProbe;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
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
            'Queue worker' => fn () => $this->checkQueue(),
            'Scheduler' => fn () => $this->checkScheduler(),
            'Object storage' => fn () => $this->checkStorage(),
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

    private function checkQueue(): string
    {
        $token = (string) Str::uuid();
        RecordQueueHeartbeat::dispatch($token);

        $deadline = microtime(true) + (int) $this->option('queue-timeout');

        while (microtime(true) < $deadline) {
            if (Cache::pull(RecordQueueHeartbeat::cacheKey($token))) {
                return 'probe job processed via "'.config('queue.default').'" connection';
            }

            usleep(250_000);
        }

        throw new RuntimeException('probe job was not processed in time — is the queue worker running?');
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

    private function checkStorage(): string
    {
        $diskName = config('filesystems.default');
        $disk = Storage::build(['throw' => true] + config("filesystems.disks.{$diskName}"));
        $path = 'infra-check/'.Str::uuid().'.txt';
        $payload = Str::random(40);

        try {
            $disk->put($path, $payload);

            if ($disk->get($path) !== $payload) {
                throw new RuntimeException('object read back did not match what was written');
            }

            // Media must never be publicly readable (master spec §66): anonymous GETs must be refused.
            if (config("filesystems.disks.{$diskName}.driver") === 's3') {
                $status = Http::timeout(5)->get($disk->url($path))->status();

                if ($status === 200) {
                    throw new RuntimeException('bucket allows anonymous reads — it must be private');
                }
            }
        } finally {
            rescue(fn () => $disk->delete($path), report: false);
        }

        return "write/read/delete ok on \"{$diskName}\" disk".(isset($status) ? ", anonymous read refused (HTTP {$status})" : '');
    }
}
