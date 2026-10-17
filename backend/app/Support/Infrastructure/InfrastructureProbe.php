<?php

namespace App\Support\Infrastructure;

use App\Jobs\Infrastructure\RecordQueueHeartbeat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * End-to-end dependency probes shared by `GET /up`, `infra:check` and the
 * production heartbeat (`ops:heartbeat`). Each check throws on failure.
 */
class InfrastructureProbe
{
    public function checkDatabase(): void
    {
        DB::connection()->select('select 1');
    }

    public function redisInUse(): bool
    {
        return in_array('redis', [
            config('cache.default'),
            config('queue.default'),
            config('session.driver'),
        ], true);
    }

    public function checkRedis(): void
    {
        Redis::connection()->ping();
    }

    /** Dispatches a probe job and waits for a worker to run it; returns the queue connection used. */
    public function checkQueue(int $timeoutSeconds): string
    {
        $token = (string) Str::uuid();
        RecordQueueHeartbeat::dispatch($token);

        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            if (Cache::pull(RecordQueueHeartbeat::cacheKey($token))) {
                return (string) config('queue.default');
            }

            usleep(250_000);
        }

        throw new RuntimeException('probe job was not processed in time — is the queue worker running?');
    }

    /**
     * Writes, reads back and deletes an object on the default disk. On S3 it
     * also proves the bucket refuses anonymous reads (master spec §66) and
     * returns the status of that anonymous request; null for other drivers.
     */
    public function checkStorage(): ?int
    {
        $diskName = config('filesystems.default');
        $disk = Storage::build(['throw' => true] + config("filesystems.disks.{$diskName}"));
        $path = 'infra-check/'.Str::uuid().'.txt';
        $payload = Str::random(40);
        $status = null;

        try {
            $disk->put($path, $payload);

            if ($disk->get($path) !== $payload) {
                throw new RuntimeException('object read back did not match what was written');
            }

            if (config("filesystems.disks.{$diskName}.driver") === 's3') {
                $status = Http::timeout(5)->get($disk->url($path))->status();

                if ($status === 200) {
                    throw new RuntimeException('bucket allows anonymous reads — it must be private');
                }
            }
        } finally {
            rescue(fn () => $disk->delete($path), report: false);
        }

        return $status;
    }

    /** Queued jobs that failed in the last $minutes (0 when failures are not stored in the database). */
    public function recentFailedJobs(int $minutes): int
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return 0;
        }

        return DB::connection(config('queue.failed.database'))
            ->table((string) config('queue.failed.table'))
            ->where('failed_at', '>=', now()->subMinutes($minutes))
            ->count();
    }
}
